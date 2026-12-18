<?php
declare(strict_types=1);

final class AdminController
{
    private RtoService $service;
    public function __construct() { $this->service = new RtoService(); }

    public function dashboard(): void
    {
        $user = Auth::requireRole('admin');
        $stats = [
            'open_applications' => (int) (Database::fetchOne("SELECT (SELECT COUNT(*) FROM vehicle_applications WHERE status IN ('submitted','in_review','info_required')) + (SELECT COUNT(*) FROM licence_applications WHERE status IN ('submitted','in_review','info_required')) AS total")['total'] ?? 0),
            'today_appointments' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM appointments WHERE appointment_date = CURRENT_DATE AND status IN ('booked','confirmed')")['total'] ?? 0),
            'unpaid_challans' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM challans WHERE status = 'unpaid'")['total'] ?? 0),
            'customers' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM users WHERE role = 'customer' AND status = 'active'")['total'] ?? 0),
            'collections' => (string) (Database::fetchOne('SELECT COALESCE(SUM(amount),0) AS total FROM payments')['total'] ?? '0'),
            'registered_vehicles' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM vehicle_applications WHERE status = 'approved'")['total'] ?? 0),
        ];
        $recent = array_slice($this->applicationRows(), 0, 6);
        $appointments = Database::fetchAll("SELECT a.*, u.name AS customer_name FROM appointments a JOIN users u ON u.id = a.user_id WHERE a.appointment_date = CURRENT_DATE AND a.status IN ('booked','confirmed') ORDER BY a.start_time LIMIT 8");
        $chart = $this->weeklyChart();
        render('admin/dashboard', ['pageTitle' => 'Service command centre', 'user' => $user, 'stats' => $stats, 'recent' => $recent, 'appointments' => $appointments, 'chart' => $chart]);
    }

    public function applications(): void
    {
        $user = Auth::requireRole('admin');
        $items = $this->applicationRows();
        $filters = ['type' => (string) ($_GET['type'] ?? 'all'), 'status' => (string) ($_GET['status'] ?? 'all'), 'search' => trim((string) ($_GET['search'] ?? ''))];
        if ($filters['type'] !== 'all') $items = array_values(array_filter($items, static fn(array $row): bool => $row['type'] === $filters['type']));
        if ($filters['status'] !== 'all') $items = array_values(array_filter($items, static fn(array $row): bool => $row['status'] === $filters['status']));
        if ($filters['search'] !== '') $items = array_values(array_filter($items, static fn(array $row): bool => str_contains(strtolower(implode(' ', [$row['reference'], $row['summary'], $row['customer_name'], $row['assigned_number'] ?? ''])), strtolower($filters['search']))));
        render('admin/applications', ['pageTitle' => 'Application review', 'user' => $user, 'applications' => $items, 'filters' => $filters]);
    }

    public function applicationDetails(): void
    {
        $user = Auth::requireRole('admin');
        $type = (string) ($_GET['type'] ?? '');
        $id = (int) ($_GET['id'] ?? 0);
        $application = $this->service->findApplication($type, $id);
        if (!$application) { http_response_code(404); render('errors/404', ['user' => $user]); return; }
        $events = applicationEvents($type, $id);
        $relatedAppointments = Database::fetchAll('SELECT a.*, u.name AS customer_name FROM appointments a JOIN users u ON u.id = a.user_id WHERE a.related_type = ? AND a.related_id = ? ORDER BY a.appointment_date DESC, a.start_time DESC', [$type, $id]);
        render('shared/application_details', ['pageTitle' => $application['reference'], 'user' => $user, 'application' => $application, 'type' => $type, 'events' => $events, 'relatedAppointments' => $relatedAppointments, 'isAdmin' => true]);
    }

    public function reviewApplication(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-applications');
        verifyCsrf();
        $type = (string) ($_POST['type'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $result = $this->service->reviewApplication($type, $id, (string) ($_POST['decision'] ?? ''), $user, (string) ($_POST['review_note'] ?? ''));
            flash('success', $result['reference'] . ' was updated to ' . statusLabel($result['status']) . ($result['assigned'] ? ' · ' . $result['assigned'] : '') . '.');
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('admin-application', ['type' => $type, 'id' => $id]);
    }

    public function appointments(): void
    {
        $user = Auth::requireRole('admin');
        $date = (string) ($_GET['date'] ?? '');
        $status = (string) ($_GET['status'] ?? 'all');
        $where = '1=1'; $params = [];
        if (validDate($date)) { $where .= ' AND a.appointment_date = ?'; $params[] = $date; }
        if (in_array($status, ['booked', 'confirmed', 'completed', 'cancelled', 'no_show'], true)) { $where .= ' AND a.status = ?'; $params[] = $status; }
        $appointments = Database::fetchAll("SELECT a.*, u.name AS customer_name, u.email FROM appointments a JOIN users u ON u.id = a.user_id WHERE {$where} ORDER BY a.appointment_date DESC, a.start_time DESC LIMIT 300", $params);
        render('admin/appointments', ['pageTitle' => 'Appointment desk', 'user' => $user, 'appointments' => $appointments, 'filters' => ['date' => $date, 'status' => $status]]);
    }

    public function updateAppointment(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-appointments');
        verifyCsrf();
        try {
            $result = $this->service->updateAppointmentStatus((int) ($_POST['id'] ?? 0), (string) ($_POST['status'] ?? ''), $user);
            flash('success', $result['reference'] . ' was updated to ' . statusLabel($result['status']) . '.');
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('admin-appointments');
    }

    public function customers(): void
    {
        $user = Auth::requireRole('admin');
        $search = trim((string) ($_GET['search'] ?? ''));
        $status = (string) ($_GET['status'] ?? 'all');
        $where = "role = 'customer'"; $params = [];
        if ($search !== '') { $where .= ' AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)'; for ($i = 0; $i < 3; $i++) $params[] = '%' . $search . '%'; }
        if (in_array($status, ['active', 'suspended'], true)) { $where .= ' AND status = ?'; $params[] = $status; }
        $customers = Database::fetchAll("SELECT u.*, (SELECT COUNT(*) FROM vehicle_applications v WHERE v.user_id = u.id) AS vehicle_applications, (SELECT COUNT(*) FROM licence_applications l WHERE l.user_id = u.id) AS licence_applications, (SELECT COUNT(*) FROM appointments a WHERE a.user_id = u.id) AS appointment_count FROM users u WHERE {$where} ORDER BY u.created_at DESC LIMIT 200", $params);
        render('admin/customers', ['pageTitle' => 'Customer records', 'user' => $user, 'customers' => $customers, 'filters' => ['search' => $search, 'status' => $status]]);
    }

    public function customerDetails(): void
    {
        $user = Auth::requireRole('admin');
        $id = (int) ($_GET['id'] ?? 0);
        $customer = Database::fetchOne("SELECT * FROM users WHERE id = ? AND role = 'customer'", [$id]);
        if (!$customer) { http_response_code(404); render('errors/404', ['user' => $user]); return; }
        $applications = $this->applicationRows($id);
        $appointments = Database::fetchAll('SELECT * FROM appointments WHERE user_id = ? ORDER BY appointment_date DESC, start_time DESC LIMIT 20', [$id]);
        $challans = Database::fetchAll('SELECT * FROM challans WHERE user_id = ? ORDER BY issued_at DESC LIMIT 20', [$id]);
        render('admin/customer_details', ['pageTitle' => $customer['name'], 'user' => $user, 'customer' => $customer, 'applications' => $applications, 'appointments' => $appointments, 'challans' => $challans]);
    }

    public function updateCustomer(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-customers');
        verifyCsrf();
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        if (!in_array($status, ['active', 'suspended'], true)) { flash('danger', 'Invalid customer status.'); redirect('admin-customers'); }
        try {
            Database::transaction(function () use ($id, $status): void {
                $customer = Database::fetchOne("SELECT id FROM users WHERE id = ? AND role = 'customer' FOR UPDATE", [$id]);
                if (!$customer) throw new DomainException('Customer not found.');
                Database::query('UPDATE users SET status = ? WHERE id = ?', [$status, $id]);
                notifyUser($id, 'Profile access ' . $status, 'Your RTO Connect demo profile is now ' . $status . '.', $status === 'active' ? 'success' : 'warning');
            });
            logActivity('customer_' . $status, 'Customer #' . $id . ' set to ' . $status, (int) $user['id']);
            flash('success', 'Customer access updated.');
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('admin-customer', ['id' => $id]);
    }

    public function records(string $type): void
    {
        $user = Auth::requireRole('admin');
        if (!in_array($type, ['vehicle', 'licence'], true)) { http_response_code(404); render('errors/404', ['user' => $user]); return; }
        $search = trim((string) ($_GET['search'] ?? ''));
        if ($type === 'vehicle') {
            $where = "a.status = 'approved'"; $params = [];
            if ($search !== '') { $where .= ' AND (a.registration_number LIKE ? OR a.make LIKE ? OR a.model LIKE ? OR u.name LIKE ?)'; for ($i = 0; $i < 4; $i++) $params[] = '%' . $search . '%'; }
            $records = Database::fetchAll("SELECT a.*, u.name AS customer_name, u.email FROM vehicle_applications a JOIN users u ON u.id = a.user_id WHERE {$where} ORDER BY a.reviewed_at DESC LIMIT 300", $params);
        } else {
            $where = "a.status = 'approved'"; $params = [];
            if ($search !== '') { $where .= ' AND (a.licence_number LIKE ? OR a.licence_class LIKE ? OR u.name LIKE ?)'; for ($i = 0; $i < 3; $i++) $params[] = '%' . $search . '%'; }
            $records = Database::fetchAll("SELECT a.*, u.name AS customer_name, u.email FROM licence_applications a JOIN users u ON u.id = a.user_id WHERE {$where} ORDER BY a.reviewed_at DESC LIMIT 300", $params);
        }
        render('admin/records', ['pageTitle' => $type === 'vehicle' ? 'Vehicle registry' : 'Licence registry', 'user' => $user, 'records' => $records, 'type' => $type, 'search' => $search]);
    }

    public function challans(): void
    {
        $user = Auth::requireRole('admin');
        $status = (string) ($_GET['status'] ?? 'all');
        $where = '1=1'; $params = [];
        if (in_array($status, ['unpaid', 'paid', 'void'], true)) { $where .= ' AND c.status = ?'; $params[] = $status; }
        $challans = Database::fetchAll("SELECT c.*, u.name AS customer_name, v.registration_number FROM challans c JOIN users u ON u.id = c.user_id LEFT JOIN vehicle_applications v ON v.id = c.vehicle_application_id WHERE {$where} ORDER BY c.issued_at DESC, c.id DESC LIMIT 300", $params);
        $stats = Database::fetchOne("SELECT COALESCE(SUM(CASE WHEN status = 'unpaid' THEN amount ELSE 0 END),0) AS due, COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END),0) AS collected, SUM(status = 'unpaid') AS unpaid_count FROM challans");
        render('admin/challans', ['pageTitle' => 'Challan management', 'user' => $user, 'challans' => $challans, 'stats' => $stats, 'status' => $status]);
    }

    public function challanForm(): void
    {
        $user = Auth::requireRole('admin');
        $old = ['due_date' => date('Y-m-d', strtotime('+30 days'))];
        $errors = [];
        if (isPost()) {
            verifyCsrf();
            $old = $_POST;
            try {
                $result = $this->service->issueChallan($_POST, $user);
                logActivity('challan_issue', $result['reference'] . ' issued', (int) $user['id']);
                flash('success', $result['reference'] . ' was issued to the customer.');
                redirect('admin-challan-details', ['id' => $result['id']]);
            } catch (DomainException $exception) { $errors[] = $exception->getMessage(); }
        }
        if ($errors) http_response_code(422);
        $customers = Database::fetchAll("SELECT id, name, email FROM users WHERE role = 'customer' AND status = 'active' ORDER BY name");
        $vehicles = Database::fetchAll("SELECT a.id, a.registration_number, a.make, a.model, a.user_id, u.name AS customer_name FROM vehicle_applications a JOIN users u ON u.id = a.user_id WHERE a.status = 'approved' ORDER BY u.name, a.registration_number");
        render('admin/challan_form', ['pageTitle' => 'Issue a demo challan', 'user' => $user, 'customers' => $customers, 'vehicles' => $vehicles, 'old' => $old, 'errors' => $errors]);
    }

    public function challanDetails(): void
    {
        $user = Auth::requireRole('admin');
        $id = (int) ($_GET['id'] ?? 0);
        $challan = $this->service->findChallan($id);
        if (!$challan) { http_response_code(404); render('errors/404', ['user' => $user]); return; }
        render('shared/challan_details', ['pageTitle' => $challan['reference'], 'user' => $user, 'challan' => $challan, 'isAdmin' => true, 'paymentToken' => '']);
    }

    public function voidChallan(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-challans');
        verifyCsrf();
        $id = (int) ($_POST['id'] ?? 0);
        try { $result = $this->service->voidChallan($id, $user, (string) ($_POST['admin_note'] ?? '')); flash('success', $result['reference'] . ' was voided.'); }
        catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('admin-challan-details', ['id' => $id]);
    }

    public function messages(): void
    {
        $user = Auth::requireRole('admin');
        $messages = Database::fetchAll('SELECT * FROM contact_messages ORDER BY created_at DESC, id DESC LIMIT 200');
        $selected = null;
        if (isset($_GET['id'])) $selected = Database::fetchOne('SELECT * FROM contact_messages WHERE id = ?', [(int) $_GET['id']]);
        render('admin/messages', ['pageTitle' => 'Support inbox', 'user' => $user, 'messages' => $messages, 'selected' => $selected]);
    }

    public function updateMessage(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-messages');
        verifyCsrf();
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        $note = trim((string) ($_POST['admin_note'] ?? ''));
        if (!in_array($status, ['new', 'in_progress', 'resolved'], true) || strlen($note) > 1000) flash('danger', 'Invalid message update.');
        elseif (!Database::fetchOne('SELECT id FROM contact_messages WHERE id = ?', [$id])) flash('danger', 'Support message not found.');
        else {
            Database::query('UPDATE contact_messages SET status = ?, admin_note = ? WHERE id = ?', [$status, $note !== '' ? $note : null, $id]);
            logActivity('message_update', 'Support message #' . $id . ' set to ' . $status, (int) $user['id']);
            flash('success', 'Support message updated.');
        }
        redirect('admin-messages', ['id' => $id]);
    }

    public function reports(): void
    {
        $user = Auth::requireRole('admin');
        $statuses = Database::fetchAll('SELECT status, COUNT(*) AS total FROM (SELECT status FROM vehicle_applications UNION ALL SELECT status FROM licence_applications) applications GROUP BY status ORDER BY status');
        $services = Database::fetchAll('SELECT service_type, COUNT(*) AS total FROM appointments GROUP BY service_type ORDER BY total DESC');
        $monthly = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = date('Y-m', strtotime('first day of -' . $i . ' months'));
            $total = Database::fetchOne('SELECT COALESCE(SUM(amount),0) AS total FROM payments WHERE DATE_FORMAT(created_at, "%Y-%m") = ?', [$month])['total'];
            $monthly[] = ['month' => $month, 'label' => date('M Y', strtotime($month . '-01')), 'total' => (string) $total];
        }
        $totals = ['customers' => (int) Database::fetchOne("SELECT COUNT(*) AS total FROM users WHERE role = 'customer'")['total'], 'vehicles' => (int) Database::fetchOne("SELECT COUNT(*) AS total FROM vehicle_applications WHERE status = 'approved'")['total'], 'licences' => (int) Database::fetchOne("SELECT COUNT(*) AS total FROM licence_applications WHERE status = 'approved'")['total'], 'appointments' => (int) Database::fetchOne('SELECT COUNT(*) AS total FROM appointments')['total'], 'collections' => (string) Database::fetchOne('SELECT COALESCE(SUM(amount),0) AS total FROM payments')['total']];
        render('admin/reports', ['pageTitle' => 'Reports & insights', 'user' => $user, 'statuses' => $statuses, 'services' => $services, 'monthly' => $monthly, 'totals' => $totals]);
    }

    public function exportReport(): void
    {
        $user = Auth::requireRole('admin');
        $rows = $this->applicationRows();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="rto-applications-' . date('Y-m-d') . '.csv"');
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Reference', 'Type', 'Customer', 'Summary', 'Status', 'Assigned number', 'Created at']);
        foreach ($rows as $row) fputcsv($output, [csvSafe($row['reference']), csvSafe(applicationTypeLabel($row['type'])), csvSafe($row['customer_name']), csvSafe($row['summary']), csvSafe($row['status']), csvSafe($row['assigned_number'] ?? ''), csvSafe($row['created_at'])]);
        fclose($output);
        logActivity('report_export', 'Application CSV exported', (int) $user['id']);
        exit;
    }

    public function settings(): void
    {
        $user = Auth::requireRole('admin');
        $settings = array_column(Database::fetchAll('SELECT setting_key, setting_value FROM settings'), 'setting_value', 'setting_key');
        render('admin/settings', ['pageTitle' => 'Office settings', 'user' => $user, 'settings' => $settings]);
    }

    public function updateSettings(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-settings');
        verifyCsrf();
        try {
            $office = requiredText($_POST['office_name'] ?? '', 'Office name', 2, 120);
            $email = strtolower(trim((string) ($_POST['support_email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) throw new DomainException('Enter a valid support email.');
            $capacity = filter_var($_POST['slot_capacity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
            $horizon = filter_var($_POST['booking_horizon'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 90]]);
            if ($capacity === false || $horizon === false) throw new DomainException('Capacity must be 1–20 and booking horizon 1–90 days.');
            Database::transaction(function () use ($office, $email, $capacity, $horizon): void {
                Database::fetchAll("SELECT setting_key FROM settings WHERE setting_key IN ('office_name','support_email','slot_capacity','booking_horizon') ORDER BY setting_key FOR UPDATE");
                $slots = Database::fetchAll('SELECT id, booked_count FROM appointment_slots WHERE appointment_date >= CURRENT_DATE ORDER BY appointment_date, start_time FOR UPDATE');
                foreach ($slots as $slot) if ((int) $slot['booked_count'] > $capacity) throw new DomainException('Capacity cannot be lower than an existing future slot booking count.');
                foreach (['office_name' => $office, 'support_email' => $email, 'slot_capacity' => (string) $capacity, 'booking_horizon' => (string) $horizon] as $key => $value) Database::query('UPDATE settings SET setting_value = ? WHERE setting_key = ?', [$value, $key]);
                if ($slots) Database::query('UPDATE appointment_slots SET capacity = ? WHERE appointment_date >= CURRENT_DATE', [$capacity]);
            });
            logActivity('settings_update', 'Office settings updated', (int) $user['id']);
            flash('success', 'Office settings and future slot capacities updated.');
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('admin-settings');
    }

    public function activity(): void
    {
        $user = Auth::requireRole('admin');
        $logs = Database::fetchAll('SELECT l.*, u.name, u.email FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.created_at DESC, l.id DESC LIMIT 300');
        render('admin/activity', ['pageTitle' => 'Activity log', 'user' => $user, 'logs' => $logs]);
    }

    private function applicationRows(?int $userId = null): array
    {
        $vehicleWhere = $userId ? ' WHERE a.user_id = ?' : '';
        $licenceWhere = $userId ? ' WHERE a.user_id = ?' : '';
        $params = $userId ? [$userId, $userId] : [];
        return Database::fetchAll("SELECT a.id, a.reference, 'vehicle' AS type, a.status, a.created_at, CONCAT(a.make, ' ', a.model) AS summary, a.registration_number AS assigned_number, u.name AS customer_name FROM vehicle_applications a JOIN users u ON u.id = a.user_id{$vehicleWhere}
            UNION ALL SELECT a.id, a.reference, 'licence', a.status, a.created_at, CONCAT(a.licence_type, ' · ', a.licence_class), a.licence_number, u.name FROM licence_applications a JOIN users u ON u.id = a.user_id{$licenceWhere} ORDER BY created_at DESC, reference DESC LIMIT 300", $params);
    }

    private function weeklyChart(): array
    {
        $chart = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime('-' . $i . ' days'));
            $applications = (int) (Database::fetchOne('SELECT (SELECT COUNT(*) FROM vehicle_applications WHERE DATE(created_at) = ?) + (SELECT COUNT(*) FROM licence_applications WHERE DATE(created_at) = ?) AS total', [$date, $date])['total'] ?? 0);
            $collections = (string) (Database::fetchOne('SELECT COALESCE(SUM(amount),0) AS total FROM payments WHERE DATE(created_at) = ?', [$date])['total'] ?? '0');
            $chart[] = ['date' => $date, 'label' => date('D', strtotime($date)), 'total' => $applications, 'collections' => $collections];
        }
        return $chart;
    }
}
