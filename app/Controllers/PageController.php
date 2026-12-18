<?php
declare(strict_types=1);

final class PageController
{
    public function home(): void
    {
        $stats = [
            'vehicles' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM vehicle_applications WHERE status = 'approved'")['total'] ?? 0),
            'licences' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM licence_applications WHERE status = 'approved'")['total'] ?? 0),
            'appointments' => (int) (Database::fetchOne("SELECT COUNT(*) AS total FROM appointments WHERE status IN ('booked','confirmed','completed')")['total'] ?? 0),
            'applications' => (int) (Database::fetchOne('SELECT (SELECT COUNT(*) FROM vehicle_applications) + (SELECT COUNT(*) FROM licence_applications) AS total')['total'] ?? 0),
        ];
        render('public/home', ['pageTitle' => 'RTO services, without the runaround', 'stats' => $stats, 'layout' => 'public']);
    }

    public function services(): void
    {
        render('public/services', ['pageTitle' => 'Mobility services', 'layout' => 'public']);
    }

    public function track(): void
    {
        $reference = strtoupper(trim((string) ($_GET['reference'] ?? '')));
        $result = null;
        $error = null;
        if ($reference !== '') {
            if (strlen($reference) < 6 || strlen($reference) > 32 || !preg_match('/^[A-Z0-9-]+$/', $reference)) $error = 'Enter a valid reference between 6 and 32 characters.';
            else {
                $result = Database::fetchOne("SELECT reference, 'Vehicle registration' AS service, status, created_at AS event_date FROM vehicle_applications WHERE reference = ?
                    UNION ALL SELECT reference, 'Driving licence', status, created_at FROM licence_applications WHERE reference = ?
                    UNION ALL SELECT reference, service_type, status, created_at FROM appointments WHERE reference = ?
                    UNION ALL SELECT reference, 'Challan', status, issued_at FROM challans WHERE reference = ? LIMIT 1", [$reference, $reference, $reference, $reference]);
                if (!$result) $error = 'No demo record matches that reference. Check the number and try again.';
            }
        }
        render('public/track', ['pageTitle' => 'Track a service', 'reference' => $reference, 'result' => $result, 'error' => $error, 'layout' => 'public']);
    }

    public function contact(): void
    {
        $old = [];
        $errors = [];
        if (isPost()) {
            verifyCsrf();
            $old = $_POST;
            try {
                $name = requiredText($_POST['name'] ?? '', 'Name', 2, 100);
                $email = strtolower(trim((string) ($_POST['email'] ?? '')));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) throw new DomainException('Enter a valid email address.');
                $phone = trim((string) ($_POST['phone'] ?? ''));
                if ($phone !== '' && !validPhone($phone)) throw new DomainException('Enter a valid phone number.');
                $subject = requiredText($_POST['subject'] ?? '', 'Subject', 3, 150);
                $message = requiredText($_POST['message'] ?? '', 'Message', 10, 2000);
                $id = Database::insert('INSERT INTO contact_messages (name, email, phone, subject, message) VALUES (?, ?, ?, ?, ?)', [$name, $email, $phone !== '' ? $phone : null, $subject, $message]);
                notifyAdmins('New support message', $subject . ' was received from ' . $name . '.');
                logActivity('contact_received', 'Support message #' . $id . ' received');
                flash('success', 'Your message is in the demo support inbox. The administrator can now review it.');
                redirect('contact');
            } catch (DomainException $exception) { $errors[] = $exception->getMessage(); }
        }
        if ($errors) http_response_code(422);
        render('public/contact', ['pageTitle' => 'Contact the service desk', 'old' => $old, 'errors' => $errors, 'layout' => 'public']);
    }
}
