<?php
declare(strict_types=1);

/**
 * Multi-process concurrency checks for a disposable database.
 * Run scripts/install.php --fresh first, then: php tests/concurrency.php
 */
require_once dirname(__DIR__) . '/app/bootstrap.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

if (($argv[1] ?? '') === '--worker') {
    runWorker();
    exit;
}

$checks = 0;
function verify(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
    echo "PASS {$checks}: {$message}\n";
}

function futureDate(int $days): string
{
    $date = new DateTime('+' . $days . ' days');
    if ($date->format('N') === '7') $date->modify('+1 day');
    return $date->format('Y-m-d');
}

function unusedDate(int $minimum = 5, int $maximum = 20): string
{
    for ($attempt = 0; $attempt < 40; $attempt++) {
        $date = futureDate(random_int($minimum, $maximum));
        $appointment = Database::fetchOne('SELECT id FROM appointments WHERE appointment_date = ? LIMIT 1', [$date]);
        $slot = Database::fetchOne('SELECT id FROM appointment_slots WHERE appointment_date = ? LIMIT 1', [$date]);
        if (!$appointment && !$slot) return $date;
    }
    throw new RuntimeException('Could not find an unused demo date. Run the fresh installer.');
}

function runWorkers(array $jobs): array
{
    $startFile = sys_get_temp_dir() . '/rto-connect-start-' . bin2hex(random_bytes(8));
    $processes = [];
    try {
        foreach ($jobs as $job) {
            $command = [PHP_BINARY];
            $ini = php_ini_loaded_file();
            if ($ini) array_push($command, '-c', $ini);
            array_push($command, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', __FILE__, '--worker');
            $environment = array_merge(getenv(), $job, ['RTO_START_FILE' => $startFile]);
            $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), $environment);
            if (!is_resource($process)) throw new RuntimeException('Unable to start concurrency worker.');
            fclose($pipes[0]);
            $processes[] = ['process' => $process, 'pipes' => $pipes, 'job' => $job];
        }
        touch($startFile);
        $results = [];
        foreach ($processes as $index => $item) {
            $stdout = stream_get_contents($item['pipes'][1]);
            $stderr = stream_get_contents($item['pipes'][2]);
            fclose($item['pipes'][1]);
            fclose($item['pipes'][2]);
            $exit = proc_close($item['process']);
            unset($processes[$index]);
            $decoded = json_decode(trim($stdout), true);
            verify(is_array($decoded) && $exit === 0 && trim($stderr) === '', 'Worker ' . $item['job']['RTO_WORKER_MODE'] . ' completed without PHP errors' . ($exit !== 0 || trim($stderr) !== '' ? ': ' . $stdout . ' ' . $stderr : ''));
            $results[] = ['job' => $item['job'], 'response' => $decoded];
        }
        return $results;
    } finally {
        @unlink($startFile);
        foreach ($processes as $item) {
            if (is_resource($item['process'])) proc_terminate($item['process']);
        }
    }
}

function createCustomer(string $prefix): array
{
    $email = $prefix . '.' . bin2hex(random_bytes(6)) . '@example.com';
    $id = Database::insert('INSERT INTO users (name, email, phone, password, role, address, city, state, pincode) VALUES (?, ?, ?, ?, "customer", ?, ?, ?, ?)', ['Concurrency ' . $prefix, $email, '9000099999', password_hash('Concurrency123', PASSWORD_DEFAULT), 'Demo Road', 'Tirupati', 'Andhra Pradesh', '517501']);
    return Database::fetchOne('SELECT * FROM users WHERE id = ?', [$id]);
}

function vehicleInput(): array
{
    return ['chassis_number' => 'R' . strtoupper(bin2hex(random_bytes(8))), 'engine_number' => 'RACE-' . strtoupper(bin2hex(random_bytes(5))), 'make' => 'Concurrency Motors', 'model' => 'Lock Test', 'vehicle_class' => 'car', 'fuel_type' => 'petrol', 'purchase_date' => date('Y-m-d', strtotime('-10 days'))];
}

function runWorker(): void
{
    $service = new RtoService();
    $mode = getenv('RTO_WORKER_MODE');
    $userId = (int) getenv('RTO_USER_ID');
    $adminId = (int) getenv('RTO_ADMIN_ID');
    try {
        $deadline = microtime(true) + 30;
        while (!file_exists(getenv('RTO_START_FILE'))) {
            if (microtime(true) > $deadline) throw new RuntimeException('Worker start barrier timed out.');
            usleep(2000);
        }
        $user = Database::fetchOne('SELECT * FROM users WHERE id = ?', [$userId]);
        $admin = $adminId ? Database::fetchOne('SELECT * FROM users WHERE id = ?', [$adminId]) : null;
        if (!$user) throw new RuntimeException('Worker user is missing.');
        $result = match ($mode) {
            'book' => $service->bookAppointment(['service_type' => getenv('RTO_SERVICE_TYPE') ?: 'general_support', 'related_application' => getenv('RTO_RELATED') ?: '', 'appointment_date' => getenv('RTO_DATE'), 'start_time' => getenv('RTO_START')], $user),
            'cancel' => $service->cancelAppointment((int) getenv('RTO_APPOINTMENT_ID'), $user),
            'pay' => $service->payChallan((int) getenv('RTO_CHALLAN_ID'), ['method' => 'simulated_upi', 'client_reference' => getenv('RTO_TOKEN'), 'confirm_simulation' => '1'], $user),
            'review' => $service->reviewApplication(getenv('RTO_APPLICATION_TYPE'), (int) getenv('RTO_APPLICATION_ID'), 'rejected', $admin, 'Concurrency review rejection'),
            'void' => $service->voidChallan((int) getenv('RTO_CHALLAN_ID'), $admin, 'Concurrency void'),
            default => throw new RuntimeException('Unknown worker mode.'),
        };
        echo json_encode(['ok' => true, 'result' => $result, 'user_id' => $userId], JSON_UNESCAPED_SLASHES);
        exit(0);
    } catch (DomainException $exception) {
        echo json_encode(['ok' => false, 'domain' => true, 'error' => $exception->getMessage(), 'user_id' => $userId], JSON_UNESCAPED_SLASHES);
        exit(0);
    } catch (Throwable $exception) {
        echo json_encode(['ok' => false, 'domain' => false, 'error' => $exception->getMessage(), 'class' => $exception::class], JSON_UNESCAPED_SLASHES);
        exit(3);
    }
}

$service = new RtoService();
$admin = Database::fetchOne("SELECT * FROM users WHERE email = 'admin@rtoconnect.local'");
if (!$admin) throw new RuntimeException('Run the fresh installer before this suite.');
Database::query("UPDATE settings SET setting_value = '3' WHERE setting_key = 'slot_capacity'");
Database::query("UPDATE settings SET setting_value = '21' WHERE setting_key = 'booking_horizon'");

// Eight distinct customers compete for three places in one slot.
$date = unusedDate(5, 10);
$users = [];
$jobs = [];
for ($i = 0; $i < 8; $i++) {
    $users[$i] = createCustomer('slot' . $i);
    $jobs[] = ['RTO_WORKER_MODE' => 'book', 'RTO_USER_ID' => (string) $users[$i]['id'], 'RTO_ADMIN_ID' => '', 'RTO_DATE' => $date, 'RTO_START' => '09:00:00', 'RTO_SERVICE_TYPE' => 'general_support', 'RTO_RELATED' => ''];
}
$bookings = runWorkers($jobs);
$successful = array_values(array_filter($bookings, fn(array $item): bool => !empty($item['response']['ok'])));
$rejected = array_values(array_filter($bookings, fn(array $item): bool => empty($item['response']['ok'])));
verify(count($successful) === 3 && count($rejected) === 5, 'Exactly three of eight concurrent bookings succeed');
foreach ($rejected as $item) verify(!empty($item['response']['domain']) && str_contains($item['response']['error'], 'full'), 'Losing booking receives a domain capacity error');
$slot = Database::fetchOne('SELECT * FROM appointment_slots WHERE appointment_date = ? AND start_time = "09:00:00"', [$date]);
verify((int) $slot['capacity'] === 3 && (int) $slot['booked_count'] === 3, 'Committed slot count equals capacity without overbooking');
verify((int) Database::fetchOne('SELECT COUNT(*) AS total FROM appointments WHERE appointment_date = ? AND start_time = "09:00:00" AND status IN ("booked","confirmed")', [$date])['total'] === 3, 'Active appointment rows match the slot counter');
verify(count(array_unique(array_column(array_column($successful, 'response'), 'user_id'))) === 3, 'Each successful booking belongs to a distinct customer');

// Concurrent retries of one cancellation must release capacity only once.
$first = $successful[0];
$cancelJobs = [];
for ($i = 0; $i < 6; $i++) $cancelJobs[] = ['RTO_WORKER_MODE' => 'cancel', 'RTO_USER_ID' => (string) $first['response']['user_id'], 'RTO_ADMIN_ID' => '', 'RTO_APPOINTMENT_ID' => (string) $first['response']['result']['id']];
$cancellations = runWorkers($cancelJobs);
verify(count(array_filter($cancellations, fn(array $item): bool => !empty($item['response']['ok']))) === 6, 'All repeated cancellation retries complete safely');
verify(count(array_filter($cancellations, fn(array $item): bool => empty($item['response']['result']['duplicate']))) === 1, 'Only one cancellation performs the transition');
verify((int) Database::fetchOne('SELECT booked_count FROM appointment_slots WHERE id = ?', [$slot['id']])['booked_count'] === 2, 'Concurrent cancellation retries release exactly one place');

// One released place can be filled once; existing personal duplicates still fail.
$rebookings = runWorkers($jobs);
verify(count(array_filter($rebookings, fn(array $item): bool => !empty($item['response']['ok']))) === 1, 'Released capacity can be reserved exactly once');
verify((int) Database::fetchOne('SELECT booked_count FROM appointment_slots WHERE id = ?', [$slot['id']])['booked_count'] === 3, 'Rebooking never exceeds the slot counter or capacity');
verify((int) Database::fetchOne('SELECT COUNT(*) AS total FROM appointments WHERE appointment_date = ? AND start_time = "09:00:00" AND status IN ("booked","confirmed")', [$date])['total'] === 3, 'Active rows still match capacity after rebooking');

// Same user, challan, method and idempotency token in six processes.
$challan = $service->issueChallan(['user_id' => $users[0]['id'], 'vehicle_application_id' => '', 'offense' => 'Concurrent payment offense', 'location' => 'Concurrency Demo Road', 'amount' => '222.22', 'due_date' => futureDate(15)], $admin);
$token = bin2hex(random_bytes(16));
$paymentJobs = [];
for ($i = 0; $i < 6; $i++) $paymentJobs[] = ['RTO_WORKER_MODE' => 'pay', 'RTO_USER_ID' => (string) $users[0]['id'], 'RTO_ADMIN_ID' => '', 'RTO_CHALLAN_ID' => (string) $challan['id'], 'RTO_TOKEN' => $token];
$payments = runWorkers($paymentJobs);
verify(count(array_filter($payments, fn(array $item): bool => !empty($item['response']['ok']))) === 6, 'All identical payment retries return safely');
verify(count(array_filter($payments, fn(array $item): bool => empty($item['response']['result']['duplicate']))) === 1, 'Only one payment performs the initial transition');
$receipts = array_map(fn(array $item): string => $item['response']['result']['receipt'] ?? $item['response']['result']['reference'], $payments);
verify(count(array_unique($receipts)) === 1, 'Every payment retry returns the same receipt');
verify((int) Database::fetchOne('SELECT COUNT(*) AS total FROM payments WHERE challan_id = ?', [$challan['id']])['total'] === 1, 'Concurrent payment retries create one payment row');
verify(Database::fetchOne('SELECT amount FROM payments WHERE challan_id = ?', [$challan['id']])['amount'] === '222.22', 'Concurrent payment preserves the exact amount');

// Pay versus void may resolve in either order, but never both or neither inconsistently.
for ($round = 0; $round < 4; $round++) {
    $raceChallan = $service->issueChallan(['user_id' => $users[1]['id'], 'vehicle_application_id' => '', 'offense' => 'Payment void race', 'location' => 'Concurrency Demo Road', 'amount' => '100.00', 'due_date' => futureDate(15)], $admin);
    $race = runWorkers([
        ['RTO_WORKER_MODE' => 'pay', 'RTO_USER_ID' => (string) $users[1]['id'], 'RTO_ADMIN_ID' => '', 'RTO_CHALLAN_ID' => (string) $raceChallan['id'], 'RTO_TOKEN' => bin2hex(random_bytes(16))],
        ['RTO_WORKER_MODE' => 'void', 'RTO_USER_ID' => (string) $users[1]['id'], 'RTO_ADMIN_ID' => (string) $admin['id'], 'RTO_CHALLAN_ID' => (string) $raceChallan['id'], 'RTO_TOKEN' => ''],
    ]);
    $winners = array_values(array_filter($race, fn(array $item): bool => !empty($item['response']['ok'])));
    verify(count($winners) === 1, "Payment/void race {$round} has exactly one winner");
    $stored = Database::fetchOne('SELECT status FROM challans WHERE id = ?', [$raceChallan['id']]);
    $paymentCount = (int) Database::fetchOne('SELECT COUNT(*) AS total FROM payments WHERE challan_id = ?', [$raceChallan['id']])['total'];
    $mode = $winners[0]['job']['RTO_WORKER_MODE'];
    verify(($mode === 'pay' && $stored['status'] === 'paid' && $paymentCount === 1) || ($mode === 'void' && $stored['status'] === 'void' && $paymentCount === 0), "Payment/void race {$round} commits a consistent final state");
}

// Booking versus rejection may resolve in either order, never a rejected active booking.
for ($round = 0; $round < 4; $round++) {
    $application = $service->createVehicleApplication(vehicleInput(), $users[2]);
    $raceDate = unusedDate(11, 19);
    $race = runWorkers([
        ['RTO_WORKER_MODE' => 'book', 'RTO_USER_ID' => (string) $users[2]['id'], 'RTO_ADMIN_ID' => '', 'RTO_DATE' => $raceDate, 'RTO_START' => '09:00:00', 'RTO_SERVICE_TYPE' => 'vehicle_registration', 'RTO_RELATED' => 'vehicle:' . $application['id']],
        ['RTO_WORKER_MODE' => 'review', 'RTO_USER_ID' => (string) $users[2]['id'], 'RTO_ADMIN_ID' => (string) $admin['id'], 'RTO_APPLICATION_TYPE' => 'vehicle', 'RTO_APPLICATION_ID' => (string) $application['id']],
    ]);
    $winners = array_values(array_filter($race, fn(array $item): bool => !empty($item['response']['ok'])));
    verify(count($winners) === 1, "Booking/review race {$round} has exactly one winner");
    $stored = Database::fetchOne('SELECT status FROM vehicle_applications WHERE id = ?', [$application['id']]);
    $active = (int) Database::fetchOne('SELECT COUNT(*) AS total FROM appointments WHERE related_type = "vehicle" AND related_id = ? AND status IN ("booked","confirmed")', [$application['id']])['total'];
    $mode = $winners[0]['job']['RTO_WORKER_MODE'];
    verify(($mode === 'book' && $stored['status'] === 'submitted' && $active === 1) || ($mode === 'review' && $stored['status'] === 'rejected' && $active === 0), "Booking/review race {$round} preserves related-application integrity");
    $raceSlot = Database::fetchOne('SELECT booked_count FROM appointment_slots WHERE appointment_date = ? AND start_time = "09:00:00"', [$raceDate]);
    verify((int) ($raceSlot['booked_count'] ?? 0) === $active, "Booking/review race {$round} keeps slot and active-row counts aligned");
}

echo "\n{$checks} concurrency checks passed.\n";
