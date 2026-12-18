<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$route = (string) ($_GET['r'] ?? 'home');
$route = preg_replace('/[^a-z0-9-]/', '', strtolower($route)) ?: 'home';

try {
    switch ($route) {
        case 'home': (new PageController())->home(); break;
        case 'services': (new PageController())->services(); break;
        case 'track': (new PageController())->track(); break;
        case 'contact': (new PageController())->contact(); break;
        case 'login': (new AuthController())->login(); break;
        case 'register': (new AuthController())->register(); break;
        case 'logout': (new AuthController())->logout(); break;

        case 'dashboard': (new CustomerController())->dashboard(); break;
        case 'applications': (new CustomerController())->applications(); break;
        case 'application-details': (new CustomerController())->applicationDetails(); break;
        case 'vehicle-application': (new CustomerController())->vehicleApplication(); break;
        case 'licence-application': (new CustomerController())->licenceApplication(); break;
        case 'application-edit': (new CustomerController())->editApplication(); break;
        case 'cancel-application': (new CustomerController())->cancelApplication(); break;
        case 'appointments': (new CustomerController())->appointments(); break;
        case 'book-appointment': (new CustomerController())->appointmentForm(); break;
        case 'cancel-appointment': (new CustomerController())->cancelAppointment(); break;
        case 'challans': (new CustomerController())->challans(); break;
        case 'challan-details': (new CustomerController())->challanDetails(); break;
        case 'pay-challan': (new CustomerController())->payChallan(); break;
        case 'vehicles': (new CustomerController())->records('vehicle'); break;
        case 'licences': (new CustomerController())->records('licence'); break;

        case 'profile': (new AuthController())->profile(); break;
        case 'change-password': (new AuthController())->changePassword(); break;
        case 'notifications': (new AuthController())->notifications(); break;

        case 'admin-dashboard': (new AdminController())->dashboard(); break;
        case 'admin-applications': (new AdminController())->applications(); break;
        case 'admin-application': (new AdminController())->applicationDetails(); break;
        case 'admin-review-application': (new AdminController())->reviewApplication(); break;
        case 'admin-appointments': (new AdminController())->appointments(); break;
        case 'admin-update-appointment': (new AdminController())->updateAppointment(); break;
        case 'admin-customers': (new AdminController())->customers(); break;
        case 'admin-customer': (new AdminController())->customerDetails(); break;
        case 'admin-update-customer': (new AdminController())->updateCustomer(); break;
        case 'admin-vehicles': (new AdminController())->records('vehicle'); break;
        case 'admin-licences': (new AdminController())->records('licence'); break;
        case 'admin-challans': (new AdminController())->challans(); break;
        case 'admin-new-challan': (new AdminController())->challanForm(); break;
        case 'admin-challan-details': (new AdminController())->challanDetails(); break;
        case 'admin-void-challan': (new AdminController())->voidChallan(); break;
        case 'admin-messages': (new AdminController())->messages(); break;
        case 'admin-update-message': (new AdminController())->updateMessage(); break;
        case 'admin-reports': (new AdminController())->reports(); break;
        case 'admin-export-report': (new AdminController())->exportReport(); break;
        case 'admin-settings': (new AdminController())->settings(); break;
        case 'admin-update-settings': (new AdminController())->updateSettings(); break;
        case 'admin-activity': (new AdminController())->activity(); break;

        default:
            http_response_code(404);
            render('errors/404', ['pageTitle' => 'Page not found']);
    }
} catch (DomainException $exception) {
    http_response_code(422);
    $errorUser = null;
    try { $errorUser = Auth::user(); } catch (Throwable $ignored) { }
    render('errors/422', ['errorMessage' => $exception->getMessage(), 'user' => $errorUser, 'pageTitle' => 'Please review the details']);
} catch (Throwable $exception) {
    error_log('RTO Connect request failed: ' . $exception->getMessage() . "\n" . $exception->getTraceAsString());
    http_response_code(500);
    if (!headers_sent()) {
        $errorUser = null;
        try { $errorUser = Auth::user(); } catch (Throwable $ignored) { }
        render('errors/500', ['errorMessage' => APP_DEBUG ? $exception->getMessage() : null, 'user' => $errorUser, 'pageTitle' => 'Request failed']);
    } else echo 'The request could not be completed. Check the protected application log.';
}
