<?php
declare(strict_types=1);

final class CustomerController
{
    private RtoService $service;
    public function __construct() { $this->service = new RtoService(); }

    public function dashboard(): void
    {
        $user = Auth::requireRole('customer');
        $id = (int) $user['id'];
        $stats = [
            'open_applications' => (int) (Database::fetchOne("SELECT (SELECT COUNT(*) FROM vehicle_applications WHERE user_id = ? AND status IN ('submitted','in_review','info_required')) + (SELECT COUNT(*) FROM licence_applications WHERE user_id = ? AND status IN ('submitted','in_review','info_required')) AS total", [$id, $id])['total'] ?? 0),
            'vehicles' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM vehicle_applications WHERE user_id = ? AND status = 'approved'", [$id])['total'] ?? 0),
            'licences' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM licence_applications WHERE user_id = ? AND status = 'approved'", [$id])['total'] ?? 0),
            'appointments' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM appointments WHERE user_id = ? AND appointment_date >= CURRENT_DATE AND status IN ('booked','confirmed')", [$id])['total'] ?? 0),
            'due_challans' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM challans WHERE user_id = ? AND status = 'unpaid'", [$id])['total'] ?? 0),
            'due_amount' => (string) (Database::fetchOne("SELECT COALESCE(SUM(amount),0) AS total FROM challans WHERE user_id = ? AND status = 'unpaid'", [$id])['total'] ?? '0'),
        ];
        $recent = Database::fetchAll("SELECT id, reference, 'vehicle' AS type, status, created_at, CONCAT(make, ' ', model) AS summary, registration_number AS assigned_number FROM vehicle_applications WHERE user_id = ?
            UNION ALL SELECT id, reference, 'licence', status, created_at, CONCAT(licence_type, ' · ', licence_class), licence_number FROM licence_applications WHERE user_id = ? ORDER BY created_at DESC LIMIT 6", [$id, $id]);
        $appointments = Database::fetchAll("SELECT * FROM appointments WHERE user_id = ? AND appointment_date >= CURRENT_DATE AND status IN ('booked','confirmed') ORDER BY appointment_date, start_time LIMIT 4", [$id]);
        $chart = $this->weeklyApplicationChart($id);
        render('customer/dashboard', ['pageTitle' => 'Customer dashboard', 'user' => $user, 'stats' => $stats, 'recent' => $recent, 'appointments' => $appointments, 'chart' => $chart]);
    }

    public function applications(): void
    {
        $user = Auth::requireRole('customer');
        $items = $this->applicationRows((int) $user['id']);
        $type = (string) ($_GET['type'] ?? 'all');
        $status = (string) ($_GET['status'] ?? 'all');
        $search = trim((string) ($_GET['search'] ?? ''));
        if ($type !== 'all') $items = array_values(array_filter($items, static fn(array $row): bool => $row['type'] === $type));
        if ($status !== 'all') $items = array_values(array_filter($items, static fn(array $row): bool => $row['status'] === $status));
        if ($search !== '') $items = array_values(array_filter($items, static fn(array $row): bool => str_contains(strtolower($row['reference'] . ' ' . $row['summary'] . ' ' . ($row['assigned_number'] ?? '')), strtolower($search))));
        render('customer/applications', ['pageTitle' => 'My applications', 'user' => $user, 'applications' => $items, 'filters' => ['type' => $type, 'status' => $status, 'search' => $search]]);
    }

    public function applicationDetails(): void
    {
        $user = Auth::requireRole('customer');
        $type = (string) ($_GET['type'] ?? '');
        $id = (int) ($_GET['id'] ?? 0);
        $application = $this->service->findApplication($type, $id, $user);
        if (!$application) { http_response_code(404); render('errors/404', ['user' => $user, 'pageTitle' => 'Application not found']); return; }
        $events = applicationEvents($type, $id);
        $relatedAppointments = Database::fetchAll('SELECT * FROM appointments WHERE related_type = ? AND related_id = ? ORDER BY appointment_date DESC, start_time DESC', [$type, $id]);
        render('shared/application_details', ['pageTitle' => $application['reference'], 'user' => $user, 'application' => $application, 'type' => $type, 'events' => $events, 'relatedAppointments' => $relatedAppointments, 'isAdmin' => false]);
    }

    public function vehicleApplication(): void { $this->applicationForm('vehicle'); }
    public function licenceApplication(): void { $this->applicationForm('licence'); }

    public function editApplication(): void
    {
        $user = Auth::requireRole('customer');
        $type = (string) ($_GET['type'] ?? ($_POST['type'] ?? ''));
        $id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
        $application = $this->service->findApplication($type, $id, $user);
        if (!$application) { http_response_code(404); render('errors/404', ['user' => $user]); return; }
        if ($application['status'] !== 'info_required') { flash('warning', 'This application is not waiting for information.'); redirect('application-details', ['type' => $type, 'id' => $id]); }
        $old = $application;
        $errors = [];
        if (isPost()) {
            verifyCsrf();
            $old = $_POST;
            try {
                $result = $this->service->resubmitApplication($type, $id, $_POST, $user);
                flash('success', $result['reference'] . ' was resubmitted for review.');
                redirect('application-details', ['type' => $type, 'id' => $id]);
            } catch (DomainException $exception) { $errors[] = $exception->getMessage(); }
        }
        if ($errors) http_response_code(422);
        render('customer/application_form', ['pageTitle' => 'Resubmit application', 'user' => $user, 'type' => $type, 'application' => $application, 'old' => $old, 'errors' => $errors]);
    }

    public function cancelApplication(): void
    {
        $user = Auth::requireRole('customer');
        if (!isPost()) redirect('applications');
        verifyCsrf();
        $type = (string) ($_POST['type'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $result = $this->service->cancelApplication($type, $id, $user);
            flash('success', $result['reference'] . ' was cancelled.');
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('application-details', ['type' => $type, 'id' => $id]);
    }

    public function appointments(): void
    {
        $user = Auth::requireRole('customer');
        $filter = (string) ($_GET['filter'] ?? 'all');
        $where = 'user_id = ?';
        $params = [$user['id']];
        if ($filter === 'upcoming') { $where .= " AND appointment_date >= CURRENT_DATE AND status IN ('booked','confirmed')"; }
        elseif ($filter === 'past') { $where .= ' AND (appointment_date < CURRENT_DATE OR status IN (\'completed\',\'cancelled\',\'no_show\'))'; }
        $appointments = Database::fetchAll("SELECT * FROM appointments WHERE {$where} ORDER BY appointment_date DESC, start_time DESC LIMIT 200", $params);
        render('customer/appointments', ['pageTitle' => 'My appointments', 'user' => $user, 'appointments' => $appointments, 'filter' => $filter]);
    }

    public function appointmentForm(): void
    {
        $user = Auth::requireRole('customer');
        $defaultDate = date('Y-m-d', strtotime('+1 day'));
        $date = (string) ($_POST['appointment_date'] ?? ($_GET['date'] ?? $defaultDate));
        if (!validDate($date)) $date = $defaultDate;
        $old = $_POST;
        $errors = [];
        if (isPost()) {
            verifyCsrf();
            try {
                $result = $this->service->bookAppointment($_POST, $user);
                flash('success', $result['reference'] . ' was booked. The slot capacity was updated atomically.');
                redirect('appointments');
            } catch (DomainException $exception) { $errors[] = $exception->getMessage(); }
        }
        if ($errors) http_response_code(422);
        $slots = $this->service->slotsForDate($date);
        $applications = $this->applicationRows((int) $user['id']);
        $horizon = max(1, min(90, (int) setting('booking_horizon', '21')));
        render('customer/appointment_form', ['pageTitle' => 'Book an appointment', 'user' => $user, 'date' => $date, 'slots' => $slots, 'applications' => $applications, 'old' => $old, 'errors' => $errors, 'minDate' => date('Y-m-d', strtotime('+1 day')), 'maxDate' => date('Y-m-d', strtotime('+' . $horizon . ' days'))]);
    }

    public function cancelAppointment(): void
    {
        $user = Auth::requireRole('customer');
        if (!isPost()) redirect('appointments');
        verifyCsrf();
        try {
            $result = $this->service->cancelAppointment((int) ($_POST['id'] ?? 0), $user);
            flash('success', $result['reference'] . ' was cancelled and its slot was released.');
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('appointments');
    }

    public function challans(): void
    {
        $user = Auth::requireRole('customer');
        $challans = Database::fetchAll('SELECT c.*, v.registration_number FROM challans c LEFT JOIN vehicle_applications v ON v.id = c.vehicle_application_id WHERE c.user_id = ? ORDER BY c.issued_at DESC, c.id DESC', [$user['id']]);
        $stats = Database::fetchOne("SELECT COALESCE(SUM(CASE WHEN status = 'unpaid' THEN amount ELSE 0 END),0) AS due, COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END),0) AS paid, SUM(status = 'unpaid') AS unpaid_count FROM challans WHERE user_id = ?", [$user['id']]);
        render('customer/challans', ['pageTitle' => 'My challans', 'user' => $user, 'challans' => $challans, 'stats' => $stats]);
    }

    public function challanDetails(): void
    {
        $user = Auth::requireRole('customer');
        $id = (int) ($_GET['id'] ?? 0);
        $challan = $this->service->findChallan($id, $user);
        if (!$challan) { http_response_code(404); render('errors/404', ['user' => $user]); return; }
        $paymentToken = $challan['status'] === 'unpaid' ? clientToken('challan_payment_' . $id) : '';
        render('shared/challan_details', ['pageTitle' => $challan['reference'], 'user' => $user, 'challan' => $challan, 'isAdmin' => false, 'paymentToken' => $paymentToken]);
    }

    public function payChallan(): void
    {
        $user = Auth::requireRole('customer');
        if (!isPost()) redirect('challans');
        verifyCsrf();
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $result = $this->service->payChallan($id, $_POST, $user);
            flash($result['duplicate'] ? 'warning' : 'success', $result['duplicate'] ? 'This simulated payment was already processed. No second receipt was created.' : 'Simulated payment complete. Receipt ' . $result['receipt'] . ' was issued; no real money moved.');
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        unset($_SESSION['challan_payment_' . $id]);
        redirect('challan-details', ['id' => $id]);
    }

    public function records(string $type): void
    {
        $user = Auth::requireRole('customer');
        if (!in_array($type, ['vehicle', 'licence'], true)) { http_response_code(404); render('errors/404', ['user' => $user]); return; }
        if ($type === 'vehicle') $records = Database::fetchAll("SELECT * FROM vehicle_applications WHERE user_id = ? AND status = 'approved' ORDER BY reviewed_at DESC", [$user['id']]);
        else $records = Database::fetchAll("SELECT * FROM licence_applications WHERE user_id = ? AND status = 'approved' ORDER BY reviewed_at DESC", [$user['id']]);
        render('customer/records', ['pageTitle' => $type === 'vehicle' ? 'My vehicles' : 'My licences', 'user' => $user, 'records' => $records, 'type' => $type]);
    }

    private function applicationForm(string $type): void
    {
        $user = Auth::requireRole('customer');
        $old = [];
        $errors = [];
        if (isPost()) {
            verifyCsrf();
            $old = $_POST;
            try {
                $result = $type === 'vehicle' ? $this->service->createVehicleApplication($_POST, $user) : $this->service->createLicenceApplication($_POST, $user);
                flash('success', $result['reference'] . ' was submitted for administrator review.');
                redirect('application-details', ['type' => $type, 'id' => $result['id']]);
            } catch (DomainException $exception) { $errors[] = $exception->getMessage(); }
        }
        if ($errors) http_response_code(422);
        render('customer/application_form', ['pageTitle' => $type === 'vehicle' ? 'Register a vehicle' : 'Apply for a licence', 'user' => $user, 'type' => $type, 'application' => null, 'old' => $old, 'errors' => $errors]);
    }

    private function applicationRows(int $userId): array
    {
        return Database::fetchAll("SELECT id, reference, 'vehicle' AS type, status, created_at, CONCAT(make, ' ', model) AS summary, registration_number AS assigned_number FROM vehicle_applications WHERE user_id = ?
            UNION ALL SELECT id, reference, 'licence', status, created_at, CONCAT(licence_type, ' · ', licence_class), licence_number FROM licence_applications WHERE user_id = ? ORDER BY created_at DESC, reference DESC LIMIT 200", [$userId, $userId]);
    }

    private function weeklyApplicationChart(?int $userId = null): array
    {
        $chart = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime('-' . $i . ' days'));
            $params = $userId ? [$userId, $date, $userId, $date] : [$date, $date];
            $userSql = $userId ? ' AND user_id = ?' : '';
            if ($userId) $sql = "SELECT (SELECT COUNT(*) FROM vehicle_applications WHERE user_id = ? AND DATE(created_at) = ?) + (SELECT COUNT(*) FROM licence_applications WHERE user_id = ? AND DATE(created_at) = ?) AS total";
            else $sql = "SELECT (SELECT COUNT(*) FROM vehicle_applications WHERE DATE(created_at) = ?) + (SELECT COUNT(*) FROM licence_applications WHERE DATE(created_at) = ?) AS total";
            $chart[] = ['date' => $date, 'label' => date('D', strtotime($date)), 'total' => (int) (Database::fetchOne($sql, $params)['total'] ?? 0)];
        }
        return $chart;
    }
}
