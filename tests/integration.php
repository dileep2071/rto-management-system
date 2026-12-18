<?php
declare(strict_types=1);

/**
 * Disposable-database integration checks. Run scripts/install.php --fresh first.
 * Usage: php tests/integration.php
 */
require_once dirname(__DIR__) . '/app/bootstrap.php';

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$service = new RtoService();
$admin = Database::fetchOne("SELECT * FROM users WHERE email = 'admin@rtoconnect.local'");
$customer = Database::fetchOne("SELECT * FROM users WHERE email = 'arav@example.com'");
$other = Database::fetchOne("SELECT * FROM users WHERE email = 'meera@example.com'");
$suspended = Database::fetchOne("SELECT * FROM users WHERE email = 'suspended@example.com'");
if (!$admin || !$customer || !$other || !$suspended) throw new RuntimeException('Run the fresh installer before this suite.');

$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
    echo "PASS {$checks}: {$message}\n";
}
function expectDomain(callable $callback, string $message, string $contains = ''): string
{
    try { $callback(); }
    catch (DomainException $exception) {
        if ($contains !== '' && !str_contains($exception->getMessage(), $contains)) throw new RuntimeException('FAIL: ' . $message . ' — unexpected message: ' . $exception->getMessage());
        check(true, $message);
        return $exception->getMessage();
    }
    throw new RuntimeException('FAIL: ' . $message . ' — DomainException was not thrown.');
}
function vehicleInput(string $chassis): array
{
    return ['chassis_number' => $chassis, 'engine_number' => 'ENG-' . strtoupper(bin2hex(random_bytes(5))), 'make' => 'Demo Motors', 'model' => 'Integration', 'vehicle_class' => 'car', 'fuel_type' => 'electric', 'purchase_date' => date('Y-m-d', strtotime('-30 days'))];
}
function futureDate(int $days): string
{
    $date = new DateTime('+' . $days . ' days');
    if ($date->format('N') === '7') $date->modify('+1 day');
    return $date->format('Y-m-d');
}

check(moneyToCents('0.01') === 1, 'Money parser preserves one paisa');
check(moneyToCents('0001.2') === 120, 'Money parser normalizes leading zeroes and one decimal');
check(centsToMoney(12345) === '123.45', 'Money formatter preserves exact paise');
check(money('1234.50') === '₹1,234.50', 'Money display uses exact decimal storage');
expectDomain(fn() => moneyToCents('1.234'), 'Money parser rejects three decimal places');
expectDomain(fn() => moneyToCents('-1.00'), 'Money parser rejects negative input');
expectDomain(fn() => moneyToCents('1e3'), 'Money parser rejects exponential notation');

$chassis = 'T' . strtoupper(bin2hex(random_bytes(8)));
$input = vehicleInput($chassis);
expectDomain(fn() => $service->createVehicleApplication(vehicleInput('SHORT'), $customer), 'Vehicle validation rejects a short chassis number', '17');
$vehicle = $service->createVehicleApplication($input, $customer);
check($vehicle['status'] === 'submitted', 'Vehicle application starts submitted');
check((int) Database::fetchOne('SELECT COUNT(*) AS total FROM application_events WHERE application_type = "vehicle" AND application_id = ?', [$vehicle['id']])['total'] === 1, 'Submission writes its initial timeline event');
expectDomain(fn() => $service->createVehicleApplication($input, $customer), 'Duplicate chassis numbers are rejected', 'already');
check((int) Database::fetchOne('SELECT COUNT(*) AS total FROM vehicle_applications WHERE chassis_number = ?', [$chassis])['total'] === 1, 'Rejected duplicate leaves no second application');

expectDomain(fn() => $service->reviewApplication('vehicle', $vehicle['id'], 'info_required', $admin, ''), 'Information request requires a note', 'note');
$service->reviewApplication('vehicle', $vehicle['id'], 'info_required', $admin, 'Please verify the demo chassis detail.');
expectDomain(fn() => $service->reviewApplication('vehicle', $vehicle['id'], 'in_review', $admin, ''), 'Information-required application cannot bypass resubmission');
expectDomain(fn() => $service->reviewApplication('vehicle', $vehicle['id'], 'approved', $admin, ''), 'Information-required application cannot be approved directly', 'resubmit');
check(Database::fetchOne('SELECT status FROM vehicle_applications WHERE id = ?', [$vehicle['id']])['status'] === 'info_required', 'Rejected transitions leave application state unchanged');
expectDomain(fn() => $service->resubmitApplication('vehicle', $vehicle['id'], $input, $other), 'Another customer cannot resubmit the application');
$service->resubmitApplication('vehicle', $vehicle['id'], $input, $customer);
$service->reviewApplication('vehicle', $vehicle['id'], 'in_review', $admin, 'Demo documents checked.');
$approvedVehicle = $service->reviewApplication('vehicle', $vehicle['id'], 'approved', $admin, 'Integration approval');
check($approvedVehicle['status'] === 'approved' && !empty($approvedVehicle['assigned']), 'Approval issues a fictional registration number');
$storedVehicle = Database::fetchOne('SELECT * FROM vehicle_applications WHERE id = ?', [$vehicle['id']]);
check(!empty($storedVehicle['registration_number']) && !empty($storedVehicle['certificate_number']), 'Approved vehicle stores registration and certificate numbers');
expectDomain(fn() => $service->reviewApplication('vehicle', $vehicle['id'], 'approved', $admin, ''), 'Closed applications cannot be approved twice', 'closed');

$licenceInput = ['licence_type' => 'renewal', 'licence_class' => 'HMV', 'date_of_birth' => '1990-01-02', 'blood_group' => 'O+'];
$licence = $service->createLicenceApplication($licenceInput, $customer);
expectDomain(fn() => $service->createLicenceApplication($licenceInput, $customer), 'Duplicate active licence applications are rejected', 'already');
$approvedLicence = $service->reviewApplication('licence', $licence['id'], 'approved', $admin, 'Integration licence approval');
$storedLicence = Database::fetchOne('SELECT * FROM licence_applications WHERE id = ?', [$licence['id']]);
$expectedExpiry = (new DateTime('today'))->modify('+10 years')->format('Y-m-d');
check(!empty($approvedLicence['assigned']) && $storedLicence['expiry_date'] === $expectedExpiry, 'Licence approval stores its number and ten-year demo expiry');

$date = futureDate(4);
expectDomain(fn() => $service->bookAppointment(['service_type' => 'general_support', 'appointment_date' => date('Y-m-d', strtotime('-1 day')), 'start_time' => '09:00:00'], $customer), 'Past appointment dates are rejected', 'future');
expectDomain(fn() => $service->bookAppointment(['service_type' => 'driving_test', 'related_application' => 'vehicle:' . $vehicle['id'], 'appointment_date' => $date, 'start_time' => '09:00:00'], $customer), 'A service rejects the wrong related application type');
expectDomain(fn() => $service->bookAppointment(['service_type' => 'vehicle_registration', 'related_application' => 'vehicle:' . $vehicle['id'], 'appointment_date' => $date, 'start_time' => '09:00:00'], $other), 'Related application ownership is enforced', 'belong');

$booking = $service->bookAppointment(['service_type' => 'general_support', 'appointment_date' => $date, 'start_time' => '09:00:00', 'notes' => 'Integration booking'], $customer);
$slot = Database::fetchOne('SELECT * FROM appointment_slots WHERE appointment_date = ? AND start_time = "09:00:00"', [$date]);
check((int) $slot['booked_count'] === 1, 'Booking increments slot capacity exactly once');
expectDomain(fn() => $service->bookAppointment(['service_type' => 'general_support', 'appointment_date' => $date, 'start_time' => '09:00:00'], $customer), 'Duplicate personal bookings are rejected', 'already');
check((int) Database::fetchOne('SELECT booked_count FROM appointment_slots WHERE id = ?', [$slot['id']])['booked_count'] === 1, 'Rejected duplicate does not increment capacity');

$linkedBooking = $service->bookAppointment(['service_type' => 'vehicle_registration', 'related_application' => 'vehicle:' . $vehicle['id'], 'appointment_date' => $date, 'start_time' => '10:00:00'], $customer);
check($linkedBooking['status'] === 'booked', 'An owned application can be linked to a visit');

$cancelChassis = 'C' . strtoupper(bin2hex(random_bytes(8)));
$cancelVehicle = $service->createVehicleApplication(vehicleInput($cancelChassis), $customer);
$cancelBooking = $service->bookAppointment(['service_type' => 'vehicle_registration', 'related_application' => 'vehicle:' . $cancelVehicle['id'], 'appointment_date' => $date, 'start_time' => '11:00:00'], $customer);
expectDomain(fn() => $service->cancelApplication('vehicle', $cancelVehicle['id'], $customer), 'Application with an active visit cannot be cancelled', 'appointment');
expectDomain(fn() => $service->reviewApplication('vehicle', $cancelVehicle['id'], 'rejected', $admin, 'Integration rejection'), 'Application with an active visit cannot be rejected', 'appointment');
$cancelled = $service->cancelAppointment($cancelBooking['id'], $customer);
check($cancelled['status'] === 'cancelled', 'Customer can cancel an upcoming appointment');
$cancelSlot = Database::fetchOne('SELECT booked_count FROM appointment_slots WHERE appointment_date = ? AND start_time = "11:00:00"', [$date]);
check((int) $cancelSlot['booked_count'] === 0, 'Cancellation releases exactly one slot');
$duplicateCancel = $service->cancelAppointment($cancelBooking['id'], $customer);
check(!empty($duplicateCancel['duplicate']), 'Repeated cancellation is idempotent');
check((int) Database::fetchOne('SELECT booked_count FROM appointment_slots WHERE appointment_date = ? AND start_time = "11:00:00"', [$date])['booked_count'] === 0, 'Repeated cancellation never releases capacity twice');
$service->cancelApplication('vehicle', $cancelVehicle['id'], $customer);
expectDomain(fn() => $service->bookAppointment(['service_type' => 'vehicle_registration', 'related_application' => 'vehicle:' . $cancelVehicle['id'], 'appointment_date' => $date, 'start_time' => '11:00:00'], $customer), 'Cancelled applications cannot receive new bookings', 'cancelled');

$statusBooking = $service->bookAppointment(['service_type' => 'general_support', 'appointment_date' => $date, 'start_time' => '12:00:00'], $customer);
expectDomain(fn() => $service->updateAppointmentStatus($statusBooking['id'], 'completed', $admin), 'Booked visit cannot skip confirmation and jump to completed', 'Confirm');
$service->updateAppointmentStatus($statusBooking['id'], 'confirmed', $admin);
check(!empty($service->updateAppointmentStatus($statusBooking['id'], 'confirmed', $admin)['duplicate']), 'Repeated confirmation is idempotent');
$service->updateAppointmentStatus($statusBooking['id'], 'completed', $admin);
check(!empty($service->updateAppointmentStatus($statusBooking['id'], 'completed', $admin)['duplicate']), 'Repeated completion is idempotent');
expectDomain(fn() => $service->cancelAppointment($statusBooking['id'], $customer), 'Completed visits cannot be cancelled', 'closed');
check((int) Database::fetchOne('SELECT booked_count FROM appointment_slots WHERE appointment_date = ? AND start_time = "12:00:00"', [$date])['booked_count'] === 1, 'Completed visit retains its historical capacity usage');

expectDomain(fn() => $service->issueChallan(['user_id' => $other['id'], 'vehicle_application_id' => $vehicle['id'], 'offense' => 'Demo offense', 'location' => 'Demo Road', 'amount' => '100.00', 'due_date' => futureDate(10)], $admin), 'Challan vehicle must belong to the selected customer', 'belong');
$challan = $service->issueChallan(['user_id' => $customer['id'], 'vehicle_application_id' => $vehicle['id'], 'offense' => 'Integration demo offense', 'location' => 'Integration Demo Road', 'amount' => '123.45', 'due_date' => futureDate(10)], $admin);
check(Database::fetchOne('SELECT amount FROM challans WHERE id = ?', [$challan['id']])['amount'] === '123.45', 'Challan stores the exact decimal amount');
$token = bin2hex(random_bytes(16));
$payment = ['method' => 'simulated_upi', 'client_reference' => $token, 'confirm_simulation' => '1'];
expectDomain(fn() => $service->payChallan($challan['id'], $payment, $other), 'Another customer cannot pay the challan', 'not found');
expectDomain(fn() => $service->payChallan($challan['id'], ['method' => 'simulated_upi', 'client_reference' => $token], $customer), 'Payment requires explicit simulation confirmation', 'Confirm');
$paid = $service->payChallan($challan['id'], $payment, $customer);
$retry = $service->payChallan($challan['id'], $payment, $customer);
check(!empty($retry['duplicate']) && $retry['reference'] === $paid['receipt'], 'Payment retry returns the original receipt');
check((int) Database::fetchOne('SELECT COUNT(*) AS total FROM payments WHERE challan_id = ?', [$challan['id']])['total'] === 1, 'Payment retry creates no second receipt');
check(Database::fetchOne('SELECT amount FROM payments WHERE challan_id = ?', [$challan['id']])['amount'] === '123.45', 'Payment captures the exact challan amount');
expectDomain(fn() => $service->payChallan($challan['id'], ['method' => 'simulated_card', 'client_reference' => $token, 'confirm_simulation' => '1'], $customer), 'Reused token cannot change payment details', 'different');
expectDomain(fn() => $service->payChallan($challan['id'], ['method' => 'simulated_upi', 'client_reference' => bin2hex(random_bytes(16)), 'confirm_simulation' => '1'], $customer), 'Paid challan cannot be paid with a new token', 'already paid');
expectDomain(fn() => $service->voidChallan($challan['id'], $admin, 'Too late'), 'Paid challan cannot be voided', 'unpaid');

$void = $service->issueChallan(['user_id' => $customer['id'], 'vehicle_application_id' => '', 'offense' => 'Void integration offense', 'location' => 'Demo Road', 'amount' => '100.00', 'due_date' => futureDate(10)], $admin);
$service->voidChallan($void['id'], $admin, 'Integration void');
expectDomain(fn() => $service->payChallan($void['id'], ['method' => 'simulated_upi', 'client_reference' => bin2hex(random_bytes(16)), 'confirm_simulation' => '1'], $customer), 'Void challan cannot be paid', 'void');

check($service->findApplication('vehicle', $vehicle['id'], $other) === null, 'Application lookup enforces ownership');
check($service->findChallan($challan['id'], $other) === null, 'Challan lookup enforces ownership');
expectDomain(fn() => $service->createVehicleApplication(vehicleInput('S' . strtoupper(bin2hex(random_bytes(8)))), $suspended), 'Suspended profiles cannot create applications', 'not active');

echo "\n{$checks} integration checks passed.\n";
