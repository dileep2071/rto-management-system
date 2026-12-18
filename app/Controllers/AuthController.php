<?php
declare(strict_types=1);

final class AuthController
{
    public function login(): void
    {
        if (Auth::user()) redirect(Auth::user()['role'] === 'admin' ? 'admin-dashboard' : 'dashboard');
        $old = [];
        $errors = [];
        if (isPost()) {
            verifyCsrf();
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');
            $old = ['email' => $email];
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '' || strlen($password) > 72) $errors[] = 'Enter a valid email and password.';
            else {
                $result = Auth::attempt($email, $password);
                if ($result['success']) redirect($result['user']['role'] === 'admin' ? 'admin-dashboard' : 'dashboard');
                $errors[] = $result['message'];
            }
        }
        if ($errors) http_response_code(422);
        render('auth/login', ['pageTitle' => 'Sign in', 'old' => $old, 'errors' => $errors, 'layout' => 'auth']);
    }

    public function register(): void
    {
        if (Auth::user()) redirect('dashboard');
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
                if (!validPhone($phone)) throw new DomainException('Enter a valid phone number.');
                $address = requiredText($_POST['address'] ?? '', 'Address', 5, 255);
                $city = requiredText($_POST['city'] ?? '', 'City', 2, 100);
                $state = requiredText($_POST['state'] ?? '', 'State', 2, 100);
                $pincode = trim((string) ($_POST['pincode'] ?? ''));
                if (!validatePincode($pincode)) throw new DomainException('Enter a 6-digit PIN code.');
                $password = (string) ($_POST['password'] ?? '');
                $this->validatePassword($password);
                if ($password !== (string) ($_POST['password_confirmation'] ?? '')) throw new DomainException('Password confirmation does not match.');
                if (empty($_POST['terms'])) throw new DomainException('Confirm that you understand this is an educational simulation.');
                if (Database::fetchOne('SELECT id FROM users WHERE email = ?', [$email])) throw new DomainException('An account with this email already exists.');
                $id = Database::insert('INSERT INTO users (name, email, phone, password, role, address, city, state, pincode) VALUES (?, ?, ?, ?, "customer", ?, ?, ?, ?)', [$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), $address, $city, $state, $pincode]);
                notifyUser($id, 'Welcome to RTO Connect', 'Your demo customer workspace is ready. All records and payments are fictional.', 'success');
                notifyAdmins('New customer registered', $name . ' created a demo customer profile.');
                logActivity('register', 'Customer profile created', $id);
                flash('success', 'Your demo profile is ready. Sign in to explore the customer workspace.');
                redirect('login');
            } catch (DomainException $exception) { $errors[] = $exception->getMessage(); }
            catch (PDOException $exception) { if ($exception->getCode() === '23000') $errors[] = 'An account with this email already exists.'; else throw $exception; }
        }
        if ($errors) http_response_code(422);
        render('auth/register', ['pageTitle' => 'Create a demo profile', 'old' => $old, 'errors' => $errors, 'layout' => 'auth']);
    }

    public function logout(): void
    {
        if (!isPost()) redirect('home');
        verifyCsrf();
        $user = Auth::user();
        if ($user) logActivity('logout', 'User signed out', (int) $user['id']);
        Auth::logout();
        flash('success', 'You have been signed out safely.');
        redirect('home');
    }

    public function profile(): void
    {
        $user = Auth::requireLogin();
        $errors = [];
        if (isPost()) {
            verifyCsrf();
            try {
                $name = requiredText($_POST['name'] ?? '', 'Name', 2, 100);
                $phone = trim((string) ($_POST['phone'] ?? ''));
                if (!validPhone($phone)) throw new DomainException('Enter a valid phone number.');
                $address = requiredText($_POST['address'] ?? '', 'Address', 5, 255);
                $city = requiredText($_POST['city'] ?? '', 'City', 2, 100);
                $state = requiredText($_POST['state'] ?? '', 'State', 2, 100);
                $pincode = trim((string) ($_POST['pincode'] ?? ''));
                if (!validatePincode($pincode)) throw new DomainException('Enter a 6-digit PIN code.');
                Database::query('UPDATE users SET name = ?, phone = ?, address = ?, city = ?, state = ?, pincode = ? WHERE id = ?', [$name, $phone, $address, $city, $state, $pincode, $user['id']]);
                logActivity('profile_update', 'Profile details updated', (int) $user['id']);
                flash('success', 'Profile details updated.');
                redirect('profile');
            } catch (DomainException $exception) { $errors[] = $exception->getMessage(); }
        }
        if ($errors) http_response_code(422);
        render('auth/profile', ['pageTitle' => 'Profile & security', 'user' => Auth::user(), 'errors' => $errors]);
    }

    public function changePassword(): void
    {
        $user = Auth::requireLogin();
        if (!isPost()) redirect('profile');
        verifyCsrf();
        try {
            $current = (string) ($_POST['current_password'] ?? '');
            $password = (string) ($_POST['new_password'] ?? '');
            $record = Database::fetchOne('SELECT password FROM users WHERE id = ?', [$user['id']]);
            if (!$record || !password_verify($current, $record['password'])) throw new DomainException('Current password is incorrect.');
            $this->validatePassword($password);
            if (password_verify($password, $record['password'])) throw new DomainException('Choose a different new password.');
            if ($password !== (string) ($_POST['password_confirmation'] ?? '')) throw new DomainException('Password confirmation does not match.');
            Database::query('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            logActivity('password_change', 'Password changed', (int) $user['id']);
            flash('success', 'Password changed successfully.');
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('profile');
    }

    public function notifications(): void
    {
        $user = Auth::requireLogin();
        if (isPost()) {
            verifyCsrf();
            if (array_key_exists('notification_id', $_POST)) {
                $id = filter_var($_POST['notification_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) throw new DomainException('Invalid notification identifier.');
                Database::query('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [$id, $user['id']]);
            } else Database::query('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$user['id']]);
            redirect('notifications');
        }
        $notifications = Database::fetchAll('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100', [$user['id']]);
        render('auth/notifications', ['pageTitle' => 'Notifications', 'user' => $user, 'notifications' => $notifications]);
    }

    private function validatePassword(string $password): void
    {
        if (strlen($password) < 8 || strlen($password) > 72 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) throw new DomainException('Password must be 8–72 characters and include a letter and a number.');
    }
}
