<?php
declare(strict_types=1);

final class RtoService
{
    public function createVehicleApplication(array $input, array $user): array
    {
        $data = $this->vehicleData($input);
        try {
            return Database::transaction(function () use ($data, $user): array {
                $this->lockActiveUser((int) $user['id']);
                if (Database::fetchOne('SELECT id FROM vehicle_applications WHERE chassis_number = ?', [$data['chassis_number']])) throw new DomainException('This chassis number already has an application.');
                $reference = $this->reference('V', 'vehicle_applications');
                $id = Database::insert('INSERT INTO vehicle_applications (reference, user_id, chassis_number, engine_number, make, model, vehicle_class, fuel_type, purchase_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$reference, $user['id'], $data['chassis_number'], $data['engine_number'], $data['make'], $data['model'], $data['vehicle_class'], $data['fuel_type'], $data['purchase_date']]);
                $this->event('vehicle', $id, 'submitted', 'Vehicle registration application submitted', (int) $user['id']);
                notifyUser((int) $user['id'], 'Application received', $reference . ' is ready for administrator review.', 'success');
                notifyAdmins('New vehicle application', $reference . ' was submitted by ' . $user['name'] . '.');
                return ['id' => $id, 'reference' => $reference, 'status' => 'submitted'];
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') throw new DomainException('The chassis number or application reference is already in use.');
            throw $exception;
        }
    }

    public function createLicenceApplication(array $input, array $user): array
    {
        $data = $this->licenceData($input);
        return Database::transaction(function () use ($data, $user): array {
            $this->lockActiveUser((int) $user['id']);
            $duplicate = Database::fetchOne("SELECT id FROM licence_applications WHERE user_id = ? AND licence_type = ? AND licence_class = ? AND status IN ('submitted','in_review','info_required')", [$user['id'], $data['licence_type'], $data['licence_class']]);
            if ($duplicate) throw new DomainException('You already have an active application for this licence type and class.');
            $reference = $this->reference('L', 'licence_applications');
            $id = Database::insert('INSERT INTO licence_applications (reference, user_id, licence_type, licence_class, date_of_birth, blood_group) VALUES (?, ?, ?, ?, ?, ?)', [$reference, $user['id'], $data['licence_type'], $data['licence_class'], $data['date_of_birth'], $data['blood_group']]);
            $this->event('licence', $id, 'submitted', 'Driving licence application submitted', (int) $user['id']);
            notifyUser((int) $user['id'], 'Application received', $reference . ' is ready for administrator review.', 'success');
            notifyAdmins('New licence application', $reference . ' was submitted by ' . $user['name'] . '.');
            return ['id' => $id, 'reference' => $reference, 'status' => 'submitted'];
        });
    }

    public function resubmitApplication(string $type, int $id, array $input, array $user): array
    {
        $table = $this->table($type);
        $data = $type === 'vehicle' ? $this->vehicleData($input) : $this->licenceData($input);
        return Database::transaction(function () use ($type, $table, $id, $data, $user): array {
            $this->lockActiveUser((int) $user['id']);
            $application = Database::fetchOne("SELECT * FROM {$table} WHERE id = ? FOR UPDATE", [$id]);
            if (!$application || (int) $application['user_id'] !== (int) $user['id']) throw new DomainException('Application not found in your profile.');
            if ($application['status'] !== 'info_required') throw new DomainException('Only applications marked information required can be resubmitted.');
            if ($type === 'vehicle') {
                if (Database::fetchOne('SELECT id FROM vehicle_applications WHERE chassis_number = ? AND id <> ?', [$data['chassis_number'], $id])) throw new DomainException('This chassis number already has another application.');
                Database::query('UPDATE vehicle_applications SET chassis_number = ?, engine_number = ?, make = ?, model = ?, vehicle_class = ?, fuel_type = ?, purchase_date = ?, status = "submitted", admin_note = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE id = ?', [$data['chassis_number'], $data['engine_number'], $data['make'], $data['model'], $data['vehicle_class'], $data['fuel_type'], $data['purchase_date'], $id]);
            } else {
                $duplicate = Database::fetchOne("SELECT id FROM licence_applications WHERE user_id = ? AND licence_type = ? AND licence_class = ? AND status IN ('submitted','in_review','info_required') AND id <> ?", [(int) $user['id'], $data['licence_type'], $data['licence_class'], $id]);
                if ($duplicate) throw new DomainException('You already have another active application for this licence type and class.');
                Database::query('UPDATE licence_applications SET licence_type = ?, licence_class = ?, date_of_birth = ?, blood_group = ?, status = "submitted", admin_note = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE id = ?', [$data['licence_type'], $data['licence_class'], $data['date_of_birth'], $data['blood_group'], $id]);
            }
            $this->event($type, $id, 'submitted', 'Requested information was resubmitted', (int) $user['id']);
            notifyAdmins('Application resubmitted', $application['reference'] . ' is ready for another review.');
            return ['id' => $id, 'reference' => $application['reference'], 'status' => 'submitted'];
        });
    }

    public function cancelApplication(string $type, int $id, array $user): array
    {
        $table = $this->table($type);
        return Database::transaction(function () use ($type, $table, $id, $user): array {
            $this->lockActiveUser((int) $user['id']);
            $application = Database::fetchOne("SELECT * FROM {$table} WHERE id = ? FOR UPDATE", [$id]);
            if (!$application || (int) $application['user_id'] !== (int) $user['id']) throw new DomainException('Application not found in your profile.');
            if (!in_array($application['status'], ['submitted', 'in_review', 'info_required'], true)) throw new DomainException('Only an open application can be cancelled.');
            $this->assertNoActiveAppointments($type, $id);
            Database::query("UPDATE {$table} SET status = 'cancelled', admin_note = 'Cancelled by customer' WHERE id = ?", [$id]);
            $this->event($type, $id, 'cancelled', 'Application cancelled by customer', (int) $user['id']);
            notifyAdmins('Application cancelled', $application['reference'] . ' was cancelled by the customer.');
            return ['id' => $id, 'reference' => $application['reference'], 'status' => 'cancelled'];
        });
    }

    public function reviewApplication(string $type, int $id, string $decision, array $admin, string $note): array
    {
        $table = $this->table($type);
        if (!in_array($decision, ['in_review', 'info_required', 'approved', 'rejected'], true)) throw new DomainException('Invalid review decision.');
        $note = trim($note);
        if (strlen($note) > 500) throw new DomainException('Review note cannot exceed 500 characters.');
        if (in_array($decision, ['info_required', 'rejected'], true) && strlen($note) < 3) throw new DomainException('Add a clear note when requesting information or rejecting an application.');

        $result = Database::transaction(function () use ($type, $table, $id, $decision, $admin, $note): array {
            $owner = Database::fetchOne("SELECT user_id FROM {$table} WHERE id = ?", [$id]);
            if (!$owner) throw new DomainException('Application not found.');
            Database::fetchOne('SELECT id FROM users WHERE id = ? FOR UPDATE', [$owner['user_id']]);
            $application = Database::fetchOne("SELECT * FROM {$table} WHERE id = ? FOR UPDATE", [$id]);
            if (!$application) throw new DomainException('Application not found.');
            if (!in_array($application['status'], ['submitted', 'in_review', 'info_required'], true)) throw new DomainException('This application has already been closed.');
            if ($application['status'] === 'info_required' && in_array($decision, ['in_review', 'approved'], true)) throw new DomainException('Wait for the customer to resubmit the requested information before continuing review or approval.');
            if ($decision === 'rejected') $this->assertNoActiveAppointments($type, $id);

            $assigned = null;
            if ($decision === 'approved' && $type === 'vehicle') {
                $registration = $this->uniqueRegistration();
                $certificate = $this->uniqueCertificate();
                Database::query('UPDATE vehicle_applications SET status = "approved", registration_number = ?, certificate_number = ?, admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?', [$registration, $certificate, $note !== '' ? $note : 'Demo registration approved', $admin['id'], $id]);
                $assigned = $registration;
            } elseif ($decision === 'approved') {
                $licenceNumber = $this->uniqueLicence();
                $issue = new DateTime('today');
                $expiry = (clone $issue)->modify($application['licence_type'] === 'learner' ? '+6 months' : '+10 years');
                Database::query('UPDATE licence_applications SET status = "approved", licence_number = ?, issue_date = ?, expiry_date = ?, admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?', [$licenceNumber, $issue->format('Y-m-d'), $expiry->format('Y-m-d'), $note !== '' ? $note : 'Demo licence approved', $admin['id'], $id]);
                $assigned = $licenceNumber;
            } else {
                Database::query("UPDATE {$table} SET status = ?, admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?", [$decision, $note, $admin['id'], $id]);
            }

            $eventNote = $note !== '' ? $note : match ($decision) {
                'approved' => 'Application approved and demo record issued',
                'in_review' => 'Application moved to administrator review',
                'info_required' => 'Additional information requested',
                'rejected' => 'Application rejected',
            };
            $this->event($type, $id, $decision, $eventNote, (int) $admin['id']);
            notifyUser((int) $application['user_id'], 'Application ' . statusLabel($decision), $application['reference'] . ': ' . $eventNote, $decision === 'approved' ? 'success' : ($decision === 'rejected' ? 'danger' : 'warning'));
            return ['id' => $id, 'reference' => $application['reference'], 'status' => $decision, 'assigned' => $assigned];
        });
        logActivity('application_' . $decision, $result['reference'] . ' set to ' . $decision, (int) $admin['id']);
        return $result;
    }

    public function findApplication(string $type, int $id, ?array $user = null): ?array
    {
        $table = $this->table($type);
        $sql = "SELECT a.*, u.name AS customer_name, u.email, u.phone, reviewer.name AS reviewer_name FROM {$table} a JOIN users u ON u.id = a.user_id LEFT JOIN users reviewer ON reviewer.id = a.reviewed_by WHERE a.id = ?";
        $params = [$id];
        if ($user && $user['role'] !== 'admin') { $sql .= ' AND a.user_id = ?'; $params[] = $user['id']; }
        return Database::fetchOne($sql, $params);
    }

    public function slotsForDate(string $date): array
    {
        $defaultCapacity = max(1, min(20, (int) setting('slot_capacity', '4')));
        $slots = [];
        foreach (slotDefinitions() as [$start, $end]) {
            $row = Database::fetchOne('SELECT capacity, booked_count FROM appointment_slots WHERE appointment_date = ? AND start_time = ?', [$date, $start]);
            $capacity = (int) ($row['capacity'] ?? $defaultCapacity);
            $booked = (int) ($row['booked_count'] ?? 0);
            $slots[] = ['start' => $start, 'end' => $end, 'capacity' => $capacity, 'booked' => $booked, 'remaining' => max(0, $capacity - $booked)];
        }
        return $slots;
    }

    public function bookAppointment(array $input, array $user): array
    {
        $service = (string) ($input['service_type'] ?? '');
        if (!in_array($service, ['vehicle_registration', 'driving_test', 'licence_service', 'challan_help', 'general_support'], true)) throw new DomainException('Choose a valid appointment service.');
        $date = (string) ($input['appointment_date'] ?? '');
        if (!validDate($date)) throw new DomainException('Choose a valid appointment date.');
        $today = new DateTime('today');
        $appointmentDate = new DateTime($date);
        $horizon = max(1, min(90, (int) setting('booking_horizon', '21')));
        if ($appointmentDate <= $today || $appointmentDate > (clone $today)->modify('+' . $horizon . ' days')) throw new DomainException('Choose a future date within the ' . $horizon . '-day booking window.');
        if ($appointmentDate->format('N') === '7') throw new DomainException('The demo office is closed on Sundays.');
        $start = (string) ($input['start_time'] ?? '');
        $end = null;
        foreach (slotDefinitions() as [$slotStart, $slotEnd]) if ($slotStart === $start) $end = $slotEnd;
        if (!$end) throw new DomainException('Choose an available appointment slot.');
        $notes = trim((string) ($input['notes'] ?? ''));
        if (strlen($notes) > 500) throw new DomainException('Appointment notes cannot exceed 500 characters.');
        [$relatedType, $relatedId] = $this->relatedInput((string) ($input['related_application'] ?? ''), $service);

        try {
            return Database::transaction(function () use ($service, $date, $start, $end, $notes, $relatedType, $relatedId, $user): array {
                $this->lockActiveUser((int) $user['id']);
                if ($relatedId !== null) $this->assertRelatedApplication($relatedType, $relatedId, (int) $user['id']);
                $capacity = max(1, min(20, (int) setting('slot_capacity', '4')));
                Database::query('INSERT INTO appointment_slots (appointment_date, start_time, end_time, capacity, booked_count) VALUES (?, ?, ?, ?, 0) ON DUPLICATE KEY UPDATE capacity = appointment_slots.capacity', [$date, $start, $end, $capacity]);
                $slot = Database::fetchOne('SELECT * FROM appointment_slots WHERE appointment_date = ? AND start_time = ? FOR UPDATE', [$date, $start]);
                if (!$slot || (int) $slot['booked_count'] >= (int) $slot['capacity']) throw new DomainException('This slot is full. Choose another time.');
                $duplicate = Database::fetchOne("SELECT id FROM appointments WHERE user_id = ? AND appointment_date = ? AND start_time = ? AND status IN ('booked','confirmed') LIMIT 1", [$user['id'], $date, $start]);
                if ($duplicate) throw new DomainException('You already have an active appointment in this slot.');
                $reference = $this->reference('A', 'appointments');
                $id = Database::insert('INSERT INTO appointments (reference, user_id, service_type, related_type, related_id, appointment_date, start_time, end_time, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$reference, $user['id'], $service, $relatedType, $relatedId, $date, $start, $end, $notes !== '' ? $notes : null]);
                Database::query('UPDATE appointment_slots SET booked_count = booked_count + 1 WHERE id = ?', [$slot['id']]);
                notifyUser((int) $user['id'], 'Appointment booked', $reference . ' is booked for ' . formatDate($date) . ' at ' . formatTime($start) . '.', 'success');
                notifyAdmins('New appointment', $reference . ' was booked by ' . $user['name'] . '.');
                return ['id' => $id, 'reference' => $reference, 'status' => 'booked'];
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') throw new DomainException('The appointment slot changed. Refresh and try again.');
            throw $exception;
        }
    }

    public function cancelAppointment(int $id, array $user): array
    {
        return $this->changeAppointmentStatus($id, 'cancelled', $user, false);
    }

    public function updateAppointmentStatus(int $id, string $status, array $admin): array
    {
        if (!in_array($status, ['confirmed', 'completed', 'cancelled', 'no_show'], true)) throw new DomainException('Invalid appointment status.');
        return $this->changeAppointmentStatus($id, $status, $admin, true);
    }

    public function issueChallan(array $input, array $admin): array
    {
        $userId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false) throw new DomainException('Choose a valid customer.');
        $vehicleId = filter_var($input['vehicle_application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (($input['vehicle_application_id'] ?? '') !== '' && $vehicleId === false) throw new DomainException('Choose a valid registered vehicle.');
        $vehicleId = $vehicleId ?: null;
        $offense = requiredText($input['offense'] ?? '', 'Offense', 3, 150);
        $location = requiredText($input['location'] ?? '', 'Location', 3, 150);
        $amountCents = moneyToCents($input['amount'] ?? '');
        if ($amountCents < 10000 || $amountCents > 5000000) throw new DomainException('Challan amount must be between ₹100.00 and ₹50,000.00.');
        $dueDate = (string) ($input['due_date'] ?? '');
        if (!validDate($dueDate)) throw new DomainException('Choose a valid due date.');
        $today = new DateTime('today');
        $due = new DateTime($dueDate);
        if ($due <= $today || $due > (clone $today)->modify('+365 days')) throw new DomainException('Due date must be within the next 365 days.');
        $note = trim((string) ($input['admin_note'] ?? ''));
        if (strlen($note) > 500) throw new DomainException('Admin note cannot exceed 500 characters.');

        return Database::transaction(function () use ($userId, $vehicleId, $offense, $location, $amountCents, $dueDate, $note, $admin): array {
            $customer = Database::fetchOne("SELECT id, name FROM users WHERE id = ? AND role = 'customer' AND status = 'active' FOR UPDATE", [$userId]);
            if (!$customer) throw new DomainException('Choose an active customer.');
            if ($vehicleId !== null) {
                $vehicle = Database::fetchOne("SELECT id FROM vehicle_applications WHERE id = ? AND user_id = ? AND status = 'approved' FOR UPDATE", [$vehicleId, $userId]);
                if (!$vehicle) throw new DomainException('The selected vehicle does not belong to this customer or is not registered.');
            }
            $reference = $this->reference('C', 'challans');
            $id = Database::insert('INSERT INTO challans (reference, user_id, vehicle_application_id, offense, location, amount, due_date, issued_by, admin_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$reference, $userId, $vehicleId, $offense, $location, centsToMoney($amountCents), $dueDate, $admin['id'], $note !== '' ? $note : null]);
            notifyUser($userId, 'New demo challan', $reference . ' was issued for ' . money(centsToMoney($amountCents)) . '. Payment here is simulated only.', 'warning');
            return ['id' => $id, 'reference' => $reference, 'status' => 'unpaid'];
        });
    }

    public function payChallan(int $id, array $input, array $user): array
    {
        $method = (string) ($input['method'] ?? '');
        if (!in_array($method, ['simulated_upi', 'simulated_card', 'simulated_netbanking'], true)) throw new DomainException('Choose a simulated payment method.');
        $clientReference = (string) ($input['client_reference'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $clientReference)) throw new DomainException('Invalid payment token. Refresh and try again.');
        if (empty($input['confirm_simulation'])) throw new DomainException('Confirm that you understand this is a simulated payment.');

        try {
            return Database::transaction(function () use ($id, $method, $clientReference, $user): array {
                $this->lockActiveUser((int) $user['id']);
                $existing = Database::fetchOne('SELECT * FROM payments WHERE client_reference = ? AND user_id = ? FOR UPDATE', [$clientReference, $user['id']]);
                if ($existing) {
                    if ((int) $existing['challan_id'] !== $id || $existing['method'] !== $method) throw new DomainException('This payment token was already used for different details.');
                    return ['id' => $id, 'reference' => $existing['receipt_number'], 'status' => 'paid', 'duplicate' => true];
                }
                $challan = Database::fetchOne('SELECT * FROM challans WHERE id = ? FOR UPDATE', [$id]);
                if (!$challan || (int) $challan['user_id'] !== (int) $user['id']) throw new DomainException('Challan not found in your profile.');
                if ($challan['status'] === 'paid') throw new DomainException('This challan is already paid.');
                if ($challan['status'] !== 'unpaid') throw new DomainException('A void challan cannot be paid.');
                $receipt = $this->uniqueReceipt();
                Database::insert('INSERT INTO payments (challan_id, user_id, amount, method, receipt_number, client_reference) VALUES (?, ?, ?, ?, ?, ?)', [$id, $user['id'], $challan['amount'], $method, $receipt, $clientReference]);
                Database::query('UPDATE challans SET status = "paid", paid_at = NOW(), receipt_number = ? WHERE id = ?', [$receipt, $id]);
                notifyUser((int) $user['id'], 'Simulated payment complete', $challan['reference'] . ' was paid with demo receipt ' . $receipt . '. No real money moved.', 'success');
                return ['id' => $id, 'reference' => $challan['reference'], 'receipt' => $receipt, 'status' => 'paid', 'duplicate' => false];
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') throw new DomainException('This payment was already processed or the token is invalid. Refresh and try again.');
            throw $exception;
        }
    }

    public function voidChallan(int $id, array $admin, string $note): array
    {
        $note = trim($note);
        if (strlen($note) > 500) throw new DomainException('Admin note cannot exceed 500 characters.');
        $result = Database::transaction(function () use ($id, $admin, $note): array {
            $owner = Database::fetchOne('SELECT user_id FROM challans WHERE id = ?', [$id]);
            if (!$owner) throw new DomainException('Challan not found.');
            Database::fetchOne('SELECT id FROM users WHERE id = ? FOR UPDATE', [$owner['user_id']]);
            $challan = Database::fetchOne('SELECT * FROM challans WHERE id = ? FOR UPDATE', [$id]);
            if (!$challan) throw new DomainException('Challan not found.');
            if ($challan['status'] !== 'unpaid') throw new DomainException('Only an unpaid challan can be voided.');
            Database::query('UPDATE challans SET status = "void", admin_note = ? WHERE id = ?', [$note !== '' ? $note : 'Voided by administrator', $id]);
            notifyUser((int) $challan['user_id'], 'Challan voided', $challan['reference'] . ' was voided by the administrator.', 'warning');
            return ['id' => $id, 'reference' => $challan['reference'], 'status' => 'void'];
        });
        logActivity('challan_void', $result['reference'] . ' voided', (int) $admin['id']);
        return $result;
    }

    public function findChallan(int $id, ?array $user = null): ?array
    {
        $sql = 'SELECT c.*, u.name AS customer_name, u.email, v.registration_number, v.make, v.model, p.method, p.client_reference, issuer.name AS issuer_name FROM challans c JOIN users u ON u.id = c.user_id LEFT JOIN vehicle_applications v ON v.id = c.vehicle_application_id LEFT JOIN payments p ON p.challan_id = c.id JOIN users issuer ON issuer.id = c.issued_by WHERE c.id = ?';
        $params = [$id];
        if ($user && $user['role'] !== 'admin') { $sql .= ' AND c.user_id = ?'; $params[] = $user['id']; }
        return Database::fetchOne($sql, $params);
    }

    private function changeAppointmentStatus(int $id, string $status, array $actor, bool $admin): array
    {
        $result = Database::transaction(function () use ($id, $status, $actor, $admin): array {
            $appointment = Database::fetchOne('SELECT * FROM appointments WHERE id = ? FOR UPDATE', [$id]);
            if (!$appointment) throw new DomainException('Appointment not found.');
            if (!$admin && (int) $appointment['user_id'] !== (int) $actor['id']) throw new DomainException('Appointment not found in your profile.');
            if ($appointment['status'] === $status) return ['id' => $id, 'reference' => $appointment['reference'], 'status' => $status, 'duplicate' => true];
            if (!in_array($appointment['status'], ['booked', 'confirmed'], true)) throw new DomainException('This appointment is already closed.');
            $startsAt = new DateTime($appointment['appointment_date'] . ' ' . $appointment['start_time']);
            if (!$admin && ($status !== 'cancelled' || $startsAt <= new DateTime())) throw new DomainException('Only an upcoming appointment can be cancelled.');
            if ($admin && $status === 'confirmed' && $appointment['status'] !== 'booked') throw new DomainException('Only a booked appointment can be confirmed.');
            if ($admin && $status === 'completed' && $appointment['status'] !== 'confirmed') throw new DomainException('Confirm the appointment before marking it completed.');
            Database::fetchOne('SELECT id FROM users WHERE id = ? FOR UPDATE', [$appointment['user_id']]);
            if ($status === 'cancelled') {
                $slot = Database::fetchOne('SELECT * FROM appointment_slots WHERE appointment_date = ? AND start_time = ? FOR UPDATE', [$appointment['appointment_date'], $appointment['start_time']]);
                if (!$slot) throw new DomainException('The appointment slot record is missing. Contact the administrator.');
                if ((int) $slot['booked_count'] > 0) Database::query('UPDATE appointment_slots SET booked_count = booked_count - 1 WHERE id = ?', [$slot['id']]);
            }
            Database::query('UPDATE appointments SET status = ? WHERE id = ?', [$status, $id]);
            notifyUser((int) $appointment['user_id'], 'Appointment ' . statusLabel($status), $appointment['reference'] . ' is now ' . statusLabel($status) . '.', $status === 'cancelled' || $status === 'no_show' ? 'warning' : 'success');
            return ['id' => $id, 'reference' => $appointment['reference'], 'status' => $status, 'duplicate' => false];
        });
        logActivity('appointment_' . $status, $result['reference'] . ' set to ' . $status, (int) $actor['id']);
        return $result;
    }

    private function vehicleData(array $input): array
    {
        $chassis = strtoupper(preg_replace('/\s+/', '', (string) ($input['chassis_number'] ?? '')));
        if (!preg_match('/^[A-Z0-9]{17}$/', $chassis)) throw new DomainException('Chassis number must contain exactly 17 letters or numbers.');
        $engine = strtoupper(trim((string) ($input['engine_number'] ?? '')));
        if (!preg_match('/^[A-Z0-9-]{6,30}$/', $engine)) throw new DomainException('Engine number must contain 6–30 letters, numbers or hyphens.');
        $class = (string) ($input['vehicle_class'] ?? '');
        if (!in_array($class, ['motorcycle', 'car', 'transport', 'other'], true)) throw new DomainException('Choose a valid vehicle class.');
        $fuel = (string) ($input['fuel_type'] ?? '');
        if (!in_array($fuel, ['petrol', 'diesel', 'electric', 'cng', 'hybrid'], true)) throw new DomainException('Choose a valid fuel type.');
        $purchaseDate = (string) ($input['purchase_date'] ?? '');
        if (!validDate($purchaseDate) || $purchaseDate > date('Y-m-d') || $purchaseDate < '1950-01-01') throw new DomainException('Enter a valid past purchase date.');
        return ['chassis_number' => $chassis, 'engine_number' => $engine, 'make' => requiredText($input['make'] ?? '', 'Make', 2, 60), 'model' => requiredText($input['model'] ?? '', 'Model', 1, 60), 'vehicle_class' => $class, 'fuel_type' => $fuel, 'purchase_date' => $purchaseDate];
    }

    private function licenceData(array $input): array
    {
        $type = (string) ($input['licence_type'] ?? '');
        if (!in_array($type, ['learner', 'permanent', 'renewal'], true)) throw new DomainException('Choose learner, permanent or renewal.');
        $class = (string) ($input['licence_class'] ?? '');
        if (!in_array($class, ['MCWG', 'LMV', 'HMV'], true)) throw new DomainException('Choose a valid licence class.');
        $dob = (string) ($input['date_of_birth'] ?? '');
        if (!validDate($dob)) throw new DomainException('Enter a valid date of birth.');
        $birth = new DateTime($dob);
        $today = new DateTime('today');
        $age = (int) $birth->diff($today)->format('%y');
        if ($birth > $today || $age < 16 || $age > 100) throw new DomainException('Date of birth must represent an age between 16 and 100 years.');
        $bloodGroup = strtoupper(trim((string) ($input['blood_group'] ?? '')));
        if ($bloodGroup !== '' && !in_array($bloodGroup, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) throw new DomainException('Choose a valid blood group.');
        return ['licence_type' => $type, 'licence_class' => $class, 'date_of_birth' => $dob, 'blood_group' => $bloodGroup !== '' ? $bloodGroup : null];
    }

    private function relatedInput(string $value, string $service): array
    {
        $requiredType = match ($service) {
            'vehicle_registration' => 'vehicle',
            'driving_test', 'licence_service' => 'licence',
            default => null,
        };
        if ($value === '') {
            if ($requiredType) throw new DomainException('Select the related ' . $requiredType . ' application for this appointment.');
            return [null, null];
        }
        if (!preg_match('/^(vehicle|licence):([1-9][0-9]*)$/', $value, $matches)) throw new DomainException('Choose a valid related application.');
        if ($requiredType && $matches[1] !== $requiredType) throw new DomainException('This service requires a related ' . $requiredType . ' application.');
        return [$matches[1], (int) $matches[2]];
    }

    private function assertRelatedApplication(?string $type, ?int $id, int $userId): void
    {
        if (!$type || !$id) return;
        $table = $this->table($type);
        $application = Database::fetchOne("SELECT id, status FROM {$table} WHERE id = ? AND user_id = ? FOR UPDATE", [$id, $userId]);
        if (!$application) throw new DomainException('The related application does not belong to your profile.');
        if (in_array($application['status'], ['cancelled', 'rejected'], true)) throw new DomainException('A cancelled or rejected application cannot be used for booking.');
    }

    private function assertNoActiveAppointments(string $type, int $id): void
    {
        $count = (int) Database::fetchOne("SELECT COUNT(*) AS total FROM appointments WHERE related_type = ? AND related_id = ? AND status IN ('booked','confirmed')", [$type, $id])['total'];
        if ($count) throw new DomainException('Cancel the related active appointment before closing this application.');
    }

    private function lockActiveUser(int $id): array
    {
        $user = Database::fetchOne('SELECT id, role, status FROM users WHERE id = ? FOR UPDATE', [$id]);
        if (!$user || $user['status'] !== 'active') throw new DomainException('This profile is not active.');
        return $user;
    }

    private function event(string $type, int $id, string $status, string $note, ?int $userId): void
    {
        Database::insert('INSERT INTO application_events (application_type, application_id, status, note, changed_by) VALUES (?, ?, ?, ?, ?)', [$type, $id, $status, $note, $userId]);
    }

    private function table(string $type): string
    {
        return match ($type) {
            'vehicle' => 'vehicle_applications',
            'licence' => 'licence_applications',
            default => throw new DomainException('Invalid application type.'),
        };
    }

    private function reference(string $prefix, string $table): string
    {
        if (!in_array($table, ['vehicle_applications', 'licence_applications', 'appointments', 'challans'], true)) throw new LogicException('Invalid reference table.');
        do { $reference = 'RTO-' . $prefix . '-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4))); }
        while (Database::fetchOne("SELECT id FROM {$table} WHERE reference = ?", [$reference]));
        return $reference;
    }

    private function uniqueRegistration(): string
    {
        do { $number = 'AP39Z' . str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT); }
        while (Database::fetchOne('SELECT id FROM vehicle_applications WHERE registration_number = ?', [$number]));
        return $number;
    }

    private function uniqueCertificate(): string
    {
        do { $number = 'RTO-CERT-' . strtoupper(bin2hex(random_bytes(5))); }
        while (Database::fetchOne('SELECT id FROM vehicle_applications WHERE certificate_number = ?', [$number]));
        return $number;
    }

    private function uniqueLicence(): string
    {
        do { $number = 'RTO-DL-' . date('Y') . '-' . (string) random_int(100000, 999999); }
        while (Database::fetchOne('SELECT id FROM licence_applications WHERE licence_number = ?', [$number]));
        return $number;
    }

    private function uniqueReceipt(): string
    {
        do { $number = 'RTO-RCPT-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4))); }
        while (Database::fetchOne('SELECT id FROM payments WHERE receipt_number = ?', [$number]));
        return $number;
    }
}
