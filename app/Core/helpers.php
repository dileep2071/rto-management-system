<?php
declare(strict_types=1);

function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }

function render(string $view, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $viewFile = APP_PATH . '/Views/' . $view . '.php';
    if (!is_file($viewFile)) throw new RuntimeException('View not found: ' . $view);
    ob_start();
    require $viewFile;
    $content = ob_get_clean();
    $layout = $data['layout'] ?? (!empty($data['user']) ? 'dashboard' : 'public');
    if (!in_array($layout, ['public', 'auth', 'dashboard'], true)) throw new RuntimeException('Invalid layout.');
    require APP_PATH . '/Views/layouts/' . $layout . '.php';
}

function url(string $route = 'home', array $params = []): string { return 'index.php?' . http_build_query(array_merge(['r' => $route], $params)); }
function asset(string $path): string { return 'assets/' . ltrim($path, '/'); }
function redirect(string $route = 'home', array $params = []): never { header('Location: ' . url($route, $params)); exit; }
function isPost(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function flash(string $type, string $message): void { $_SESSION['flashes'][] = ['type' => $type, 'message' => $message]; }
function flashes(): array { $items = $_SESSION['flashes'] ?? []; unset($_SESSION['flashes']); return $items; }
function csrfToken(): string { if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); return $_SESSION['csrf_token']; }
function csrfField(): string { return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">'; }
function clientToken(string $key): string
{
    if (empty($_SESSION[$key])) $_SESSION[$key] = bin2hex(random_bytes(16));
    return $_SESSION[$key];
}
function verifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (is_string($token) && hash_equals(csrfToken(), $token)) return;
    http_response_code(419);
    exit('Your session expired. Please go back, refresh the page, and try again.');
}
function jsonResponse(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
function formatDate(?string $date, string $format = 'd M Y'): string
{
    if (!$date) return '—';
    $timestamp = strtotime($date);
    return $timestamp ? date($format, $timestamp) : (string) $date;
}
function formatTime(?string $time): string { return $time ? date('h:i A', strtotime($time)) : '—'; }
function old(string $key, array $data, string $default = ''): string { return e($data[$key] ?? $default); }

function databaseMoneyToCents(mixed $amount): int
{
    $value = trim((string) $amount);
    if (!preg_match('/^(-?)([0-9]+)(?:\.([0-9]{1,2}))?$/', $value, $matches)) throw new DomainException('Invalid decimal amount read from storage.');
    $significant = ltrim($matches[2], '0');
    if (strlen($significant) > 12) throw new DomainException('The stored decimal amount is too large.');
    $rupees = $significant === '' ? '0' : $significant;
    $cents = ((int) $rupees * 100) + (int) str_pad($matches[3] ?? '', 2, '0');
    return $matches[1] === '-' ? -$cents : $cents;
}
function moneyToCents(mixed $amount): int
{
    $value = trim((string) $amount);
    if (!preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/', $value)) throw new DomainException('Enter a valid amount with up to two decimal places.');
    [$rupees, $paise] = array_pad(explode('.', $value, 2), 2, '');
    $significant = ltrim($rupees, '0');
    if (strlen($significant) > 8) throw new DomainException('The amount is too large for this demonstration.');
    $rupees = $significant === '' ? '0' : $significant;
    return ((int) $rupees * 100) + (int) str_pad($paise, 2, '0');
}
function centsToMoney(int $cents): string
{
    $absolute = abs($cents);
    return ($cents < 0 ? '-' : '') . intdiv($absolute, 100) . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
}
function money(mixed $amount): string
{
    $cents = databaseMoneyToCents($amount);
    $absolute = abs($cents);
    return '₹' . ($cents < 0 ? '-' : '') . number_format(intdiv($absolute, 100), 0, '.', ',') . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
}
function moneyPlain(mixed $amount): string { return centsToMoney(databaseMoneyToCents($amount)); }

function statusClass(string $status): string
{
    return match ($status) {
        'approved', 'active', 'completed', 'confirmed', 'paid', 'resolved', 'success', 'registered', 'issued' => 'success',
        'submitted', 'booked', 'in_review', 'info_required', 'unpaid', 'new', 'warning', 'pending' => 'warning',
        'rejected', 'cancelled', 'void', 'suspended', 'no_show', 'danger' => 'danger',
        'in_progress', 'info' => 'info',
        default => 'neutral',
    };
}
function statusLabel(string $status): string
{
    return ucwords(str_replace('_', ' ', $status));
}
function badge(string $status): string { return '<span class="badge badge-' . e(statusClass($status)) . '"><span></span>' . e(statusLabel($status)) . '</span>'; }
function applicationTypeLabel(string $type): string { return $type === 'vehicle' ? 'Vehicle registration' : 'Driving licence'; }
function serviceLabel(string $service): string
{
    return match ($service) {
        'vehicle_registration' => 'Vehicle registration',
        'driving_test' => 'Driving test',
        'licence_service' => 'Licence service',
        'challan_help' => 'Challan assistance',
        'general_support' => 'General support',
        default => ucwords(str_replace('_', ' ', $service)),
    };
}
function slotDefinitions(): array
{
    return [
        ['09:00:00', '10:00:00'], ['10:00:00', '11:00:00'], ['11:00:00', '12:00:00'],
        ['12:00:00', '13:00:00'], ['14:00:00', '15:00:00'], ['15:00:00', '16:00:00'], ['16:00:00', '17:00:00'],
    ];
}
function validDate(string $date): bool
{
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
}
function requiredText(mixed $value, string $label, int $min, int $max): string
{
    $text = trim((string) $value);
    if (strlen($text) < $min || strlen($text) > $max) throw new DomainException($label . ' must be between ' . $min . ' and ' . $max . ' characters.');
    return $text;
}
function validatePincode(string $pincode): bool { return (bool) preg_match('/^[0-9]{6}$/', $pincode); }
function validPhone(string $phone): bool { return (bool) preg_match('/^[0-9+ -]{10,20}$/', $phone); }
function initials(string $name): string { $parts = preg_split('/\s+/', trim($name)) ?: []; return strtoupper(substr($parts[0] ?? 'U', 0, 1) . substr($parts[1] ?? '', 0, 1)); }
function csvSafe(mixed $value): string
{
    $text = (string) $value;
    if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) $text = "'" . $text;
    return '"' . str_replace('"', '""', $text) . '"';
}

function setting(string $key, string $default = ''): string
{
    static $settings = null;
    if ($settings === null) {
        try { $settings = array_column(Database::fetchAll('SELECT setting_key, setting_value FROM settings'), 'setting_value', 'setting_key'); }
        catch (Throwable $exception) { $settings = []; }
    }
    return (string) ($settings[$key] ?? $default);
}
function logActivity(string $action, string $description, ?int $userId = null): void
{
    try { Database::insert('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)', [$userId ?? ($_SESSION['user_id'] ?? null), $action, $description, $_SERVER['REMOTE_ADDR'] ?? 'local']); }
    catch (Throwable $exception) { error_log('Activity log failed: ' . $exception->getMessage()); }
}
function notifyUser(int $userId, string $title, string $message, string $type = 'info'): void
{
    Database::insert('INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)', [$userId, $title, $message, $type]);
}
function notifyAdmins(string $title, string $message): void
{
    Database::query('INSERT INTO notifications (user_id, title, message, type) SELECT id, ?, ?, "info" FROM users WHERE role = "admin" AND status = "active"', [$title, $message]);
}
function applicationEvents(string $type, int $applicationId): array
{
    return Database::fetchAll('SELECT ev.*, u.name AS changed_by_name FROM application_events ev LEFT JOIN users u ON u.id = ev.changed_by WHERE ev.application_type = ? AND ev.application_id = ? ORDER BY ev.created_at, ev.id', [$type, $applicationId]);
}

function icon(string $name, int $size = 20): string
{
    $paths = [
        'home' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v10h13V10M9 20v-6h6v6"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'car' => '<path d="m5 11 1.5-4.5h11L19 11M3 13a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5H3Z"/><path d="M5 18v2M19 18v2M6.5 14h2M15.5 14h2"/>',
        'licence' => '<rect x="2.5" y="4" width="19" height="16" rx="3"/><circle cx="8" cy="11" r="2.5"/><path d="M4.5 17c.8-2 2.2-3 3.5-3s2.7 1 3.5 3M14 9h4M14 13h4M14 17h3"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4M17 3v4M3 10h18M7 14h3M14 14h3M7 17h3"/>',
        'challan' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2Z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h6"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.83 2.83-.06-.06A1.7 1.7 0 0 0 15 19.4a1.7 1.7 0 0 0-1 .6 1.7 1.7 0 0 0-.4 1.1V21h-4v-.09A1.7 1.7 0 0 0 8.6 19.4a1.7 1.7 0 0 0-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.6-1H3v-4h.09A1.7 1.7 0 0 0 4.6 9a1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.83-2.83.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.6V3h4v.09A1.7 1.7 0 0 0 15 4.6a1.7 1.7 0 0 0 1.88-.34l.06-.06 2.83 2.83-.06.06A1.7 1.7 0 0 0 19.4 15Z"/>',
        'logout' => '<path d="M10 17l5-5-5-5M15 12H3M15 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/>',
        'download' => '<path d="M12 3v12m-5-5 5 5 5-5M4 19h16"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.69 2.8a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.9.33 1.84.56 2.8.69A2 2 0 0 1 22 16.9Z"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'road' => '<path d="M8 3 5 21M16 3l3 18M12 3v4M12 11v4M12 19v2"/>',
        'wallet' => '<path d="M4 6.5h14a2 2 0 0 1 2 2V19H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12v3.5"/><path d="M15 11h7v5h-7a2.5 2.5 0 0 1 0-5Z"/>',
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2Z"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'filter' => '<path d="M3 5h18l-7 8v6l-4 2v-8Z"/>',
    ];
    $path = $paths[$name] ?? $paths['info'];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}
