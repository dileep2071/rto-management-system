#!/usr/bin/env python3
"""HTTP workflow checks for a disposable RTO Connect installation.

Usage: BASE_URL=http://127.0.0.1:8086/ python3 tests/http_workflows.py
Requires Python requests and beautifulsoup4. Run the fresh installer first.
"""
import os
import re
import secrets
import sys
from datetime import datetime, timedelta
from urllib.parse import parse_qs, quote, urljoin, urlparse

import requests
from bs4 import BeautifulSoup

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:8086/')
if not BASE.endswith('/'):
    BASE += '/'
checks = 0


def ok(condition, label, response=None):
    global checks
    if response is not None:
        bad = any(marker in response.text for marker in ('Fatal error', 'Undefined variable', 'Undefined array key', 'RTO Connect request failed'))
        condition = condition and not bad
    if not condition:
        detail = '' if response is None else f'\nStatus: {response.status_code}\nURL: {response.url}\n{response.text[:1800]}'
        raise AssertionError('FAIL: ' + label + detail)
    checks += 1
    print(f'PASS {checks}: {label}')


def params(url):
    return {key: values[-1] for key, values in parse_qs(urlparse(url).query).items()}


def soup(response):
    return BeautifulSoup(response.text, 'html.parser')


def row_containing(response, text):
    for row in soup(response).find_all('tr'):
        if text in row.get_text(' ', strip=True):
            return row
    return None


def input_value(root, name):
    field = root.find('input', {'name': name}) if hasattr(root, 'find') else None
    return field.get('value', '') if field else ''


def reference(response, prefix):
    match = re.search(rf'RTO-{prefix}-\d{{6}}-[A-F0-9]{{8}}', soup(response).get_text(' ', strip=True))
    return match.group(0) if match else None


def future_date(days):
    value = datetime.now() + timedelta(days=days)
    if value.weekday() == 6:
        value += timedelta(days=1)
    return value.strftime('%Y-%m-%d')


class Client:
    def __init__(self):
        self.http = requests.Session()
        self.http.trust_env = False
        self.token = None

    def url(self, route):
        if route.startswith('http://') or route.startswith('https://'):
            return route
        if route.startswith('index.php'):
            return urljoin(BASE, route)
        return urljoin(BASE, 'index.php?r=' + route)

    def absorb(self, response):
        if 'text/html' in response.headers.get('Content-Type', ''):
            field = soup(response).find('input', {'name': 'csrf_token'})
            if field and field.get('value'):
                self.token = field['value']
        return response

    def get(self, route, expected=200):
        response = self.http.get(self.url(route), allow_redirects=False, timeout=20)
        ok(response.status_code == expected, f'GET {route} returns {expected}', response)
        return self.absorb(response)

    def post(self, route, data, expected=302):
        payload = dict(data)
        if self.token and 'csrf_token' not in payload:
            payload['csrf_token'] = self.token
        response = self.http.post(self.url(route), data=payload, allow_redirects=False, timeout=20)
        ok(response.status_code == expected, f'POST {route} returns {expected}', response)
        return self.absorb(response)

    def follow(self, response, expected=200):
        location = response.headers.get('Location')
        ok(bool(location), 'Redirect provides a Location header', response)
        return self.get(location, expected)

    def login(self, email, password, expected_route):
        self.get('login')
        response = self.post('login', {'email': email, 'password': password})
        ok(params(response.headers['Location']).get('r') == expected_route, f'{email} reaches {expected_route}', response)
        return response


# Public rendering, headers, routing and login defenses.
public = Client()
home = public.get('home')
ok("default-src 'self'" in home.headers.get('Content-Security-Policy', ''), 'Content Security Policy is present', home)
ok(home.headers.get('X-Content-Type-Options') == 'nosniff', 'MIME sniffing protection is present', home)
ok(home.headers.get('X-Frame-Options') == 'SAMEORIGIN', 'Frame protection is present', home)
external = [tag.get('src') or tag.get('href') for tag in soup(home).find_all(['script', 'img', 'link']) if (tag.get('src') or tag.get('href') or '').startswith(('http://', 'https://', '//'))]
ok(not external, 'Page assets are locally hosted')
public.get('route-that-does-not-exist', 404)
public.get('login')
bad_csrf = public.post('login', {'email': 'arav@example.com', 'password': 'Customer@123', 'csrf_token': '0' * 64}, 419)
ok('session expired' in bad_csrf.text.lower(), 'Invalid CSRF token is rejected', bad_csrf)

throttle = Client()
throttle.get('login')
for attempt in range(5):
    throttle.post('login', {'email': 'arav@example.com', 'password': 'wrong-password'}, 422)
limited = throttle.post('login', {'email': 'arav@example.com', 'password': 'Customer@123'}, 422)
ok('Too many login attempts' in limited.text, 'Sixth login attempt is throttled', limited)

suspended = Client()
suspended.get('login')
suspended_login = suspended.post('login', {'email': 'suspended@example.com', 'password': 'Customer@123'}, 422)
ok('suspended' in suspended_login.text.lower(), 'Seeded suspended account cannot sign in', suspended_login)

customer_demo = Client()
customer_demo.login('arav@example.com', 'Customer@123', 'dashboard')
admin = Client()
admin.login('admin@rtoconnect.local', 'Admin@123', 'admin-dashboard')

# Registration, profile, password, notifications and logout.
email = f'http.{secrets.token_hex(5)}@example.com'
password = 'Start123'
registration = {
    'name': 'HTTP Integration User', 'email': email, 'phone': '9000077777',
    'address': '18 Integration Road', 'city': 'Tirupati', 'state': 'Andhra Pradesh',
    'pincode': '517501', 'password': password, 'password_confirmation': password, 'terms': '1',
}
register = Client()
register.get('register')
weak = dict(registration, password='weak', password_confirmation='weak')
register.post('register', weak, 422)
created = register.post('register', registration)
ok(params(created.headers['Location']).get('r') == 'login', 'Valid registration redirects to login', created)
duplicate = Client()
duplicate.get('register')
duplicate.post('register', registration, 422)

customer = Client()
customer.login(email, password, 'dashboard')
profile = customer.get('profile')
profile_data = {
    'name': 'HTTP Test <b>User</b>', 'phone': '9000077777', 'address': '18 Integration Road',
    'city': 'Tirupati', 'state': 'Andhra Pradesh', 'pincode': '517501',
}
updated = customer.post('profile', profile_data)
profile = customer.follow(updated)
ok('HTTP Test &lt;b&gt;User&lt;/b&gt;' in profile.text and 'HTTP Test <b>User</b>' not in profile.text, 'Profile HTML is escaped', profile)
wrong_password = customer.post('change-password', {'current_password': 'incorrect', 'new_password': 'NewPass123', 'password_confirmation': 'NewPass123'})
profile = customer.follow(wrong_password)
ok('Current password is incorrect' in profile.text, 'Wrong current password is rejected', profile)
customer.get('profile')
changed = customer.post('change-password', {'current_password': password, 'new_password': 'NewPass123', 'password_confirmation': 'NewPass123'})
profile = customer.follow(changed)
ok('Password changed successfully' in profile.text, 'Password change succeeds with the current password', profile)
invalid_notification = customer.post('notifications', {'notification_id': 'not-an-id'}, 422)
ok('Invalid notification identifier' in invalid_notification.text, 'Malformed notification ID does not mark everything read', invalid_notification)
customer.get('notifications')
marked = customer.post('notifications', {})
notifications = customer.follow(marked)
ok(not soup(notifications).select('.notification-item.unread'), 'Mark-all notification action completes', notifications)
customer.get('dashboard')
customer.post('logout', {})
old_login = Client()
old_login.get('login')
old_login.post('login', {'email': email, 'password': password}, 422)
customer = Client()
customer.login(email, 'NewPass123', 'dashboard')
password = 'NewPass123'

# Customer application forms and ownership-safe cancellation.
vehicle = {
    'chassis_number': 'H' + secrets.token_hex(8).upper(), 'engine_number': 'HTTP-ENG-1001',
    'make': 'HTTP Motors', 'model': 'Workflow', 'vehicle_class': 'car',
    'fuel_type': 'hybrid', 'purchase_date': future_date(-30),
}
customer.get('vehicle-application')
customer.post('vehicle-application', dict(vehicle, chassis_number='SHORT'), 422)
created_vehicle = customer.post('vehicle-application', vehicle)
vehicle_id = params(created_vehicle.headers['Location'])['id']
vehicle_details = customer.follow(created_vehicle)
vehicle_reference = reference(vehicle_details, 'V')
ok(bool(vehicle_reference), 'Vehicle form creates a trackable reference', vehicle_details)
customer.post('vehicle-application', vehicle, 422)

cancel_vehicle = dict(vehicle, chassis_number='X' + secrets.token_hex(8).upper(), engine_number='HTTP-ENG-1002')
created_cancel_vehicle = customer.post('vehicle-application', cancel_vehicle)
cancel_vehicle_id = params(created_cancel_vehicle.headers['Location'])['id']
customer.follow(created_cancel_vehicle)
cancelled_application = customer.post('cancel-application', {'type': 'vehicle', 'id': cancel_vehicle_id})
cancelled_details = customer.follow(cancelled_application)
ok('Cancelled' in cancelled_details.text, 'Customer application cancellation route completes', cancelled_details)

licence = {'licence_type': 'permanent', 'licence_class': 'LMV', 'date_of_birth': '1992-04-05', 'blood_group': 'A+'}
created_licence = customer.post('licence-application', licence)
licence_id = params(created_licence.headers['Location'])['id']
licence_details = customer.follow(created_licence)
licence_reference = reference(licence_details, 'L')
ok(bool(licence_reference), 'Licence form creates a trackable reference', licence_details)

# Appointment form validation, booking, duplicate rejection and cancellation.
date = future_date(4)
customer.get('book-appointment&date=' + date)
missing_related = customer.post('book-appointment', {'service_type': 'vehicle_registration', 'related_application': '', 'appointment_date': date, 'start_time': '09:00:00'}, 422)
ok('related vehicle' in missing_related.text, 'Appointment form enforces related application rules', missing_related)
booking_data = {'service_type': 'general_support', 'related_application': '', 'appointment_date': date, 'start_time': '09:00:00', 'notes': 'HTTP integration'}
booked = customer.post('book-appointment', booking_data)
appointments = customer.follow(booked)
appointment_reference = reference(appointments, 'A')
appointment_row = row_containing(appointments, appointment_reference or 'NO-REFERENCE')
ok(appointment_row is not None, 'Booked appointment appears in customer history', appointments)
appointment_id = input_value(appointment_row, 'id')
ok(bool(appointment_id), 'Appointment cancellation form exposes its record ID')
customer.post('book-appointment', booking_data, 422)
cancelled = customer.post('cancel-appointment', {'id': appointment_id})
appointments = customer.follow(cancelled)
ok('Cancelled' in row_containing(appointments, appointment_reference).get_text(), 'Appointment cancellation route updates status', appointments)
repeated_cancellation = customer.post('cancel-appointment', {'id': appointment_id})
customer.follow(repeated_cancellation)

second_booking = customer.post('book-appointment', dict(booking_data, start_time='10:00:00'))
appointments = customer.follow(second_booking)
second_reference = reference(appointments, 'A')
second_row = row_containing(appointments, second_reference)
second_appointment_id = input_value(second_row, 'id')
ok(bool(second_appointment_id), 'Second appointment is available for administrator review')

# Public contact form and escaped support content.
subject = f'HTTP support {secrets.token_hex(3)} <b>subject</b>'
contact = Client()
contact.get('contact')
contact.post('contact', {'name': 'HTTP Visitor', 'email': 'visitor@example.com', 'phone': '', 'subject': 'Hi', 'message': 'short'}, 422)
sent = contact.post('contact', {'name': 'HTTP Visitor', 'email': 'visitor@example.com', 'phone': '9000088888', 'subject': subject, 'message': 'This is a complete HTTP integration support message.'})
contact.follow(sent)

# Administrator review, resubmission and approval through real forms.
review = admin.post('admin-review-application', {'type': 'licence', 'id': licence_id, 'decision': 'info_required', 'review_note': 'Please confirm the HTTP demo birth date.'})
review_details = admin.follow(review)
ok('Info Required' in review_details.text, 'Administrator can request information', review_details)
bypass = admin.post('admin-review-application', {'type': 'licence', 'id': licence_id, 'decision': 'in_review', 'review_note': ''})
bypass_details = admin.follow(bypass)
ok('resubmit' in bypass_details.text and 'Info Required' in bypass_details.text, 'HTTP review cannot bypass required resubmission', bypass_details)
customer.get(f'application-edit&type=licence&id={licence_id}')
resubmitted = customer.post('application-edit', dict(licence, type='licence', id=licence_id))
resubmitted_details = customer.follow(resubmitted)
ok('Submitted' in resubmitted_details.text, 'Customer resubmission route returns application to review', resubmitted_details)
approved = admin.post('admin-review-application', {'type': 'licence', 'id': licence_id, 'decision': 'approved', 'review_note': 'HTTP integration approval'})
approved_details = admin.follow(approved)
ok('FICTIONAL RECORD ISSUED' in approved_details.text and 'RTO-DL-' in approved_details.text, 'Administrator approval issues a demo licence', approved_details)
licences = customer.get('licences')
issued_licence = re.search(r'RTO-DL-\d{4}-\d{6}', approved_details.text)
ok(issued_licence and issued_licence.group(0) in licences.text, 'Approved licence number appears in customer records', licences)

confirmed = admin.post('admin-update-appointment', {'id': second_appointment_id, 'status': 'confirmed'})
admin_appointments = admin.follow(confirmed)
ok('Confirmed' in row_containing(admin_appointments, second_reference).get_text(), 'Administrator can confirm a booked visit', admin_appointments)
completed = admin.post('admin-update-appointment', {'id': second_appointment_id, 'status': 'completed'})
admin_appointments = admin.follow(completed)
ok('Completed' in row_containing(admin_appointments, second_reference).get_text(), 'Administrator can complete a confirmed visit', admin_appointments)

# Locate the new customer in the administrator registry.
customers = admin.get('admin-customers&search=' + quote(email))
customer_row = row_containing(customers, email)
customer_link = customer_row.find('a', href=re.compile('admin-customer'))
customer_id = params(customer_link['href'])['id']
ok(bool(customer_id), 'Administrator can locate the registered customer')

# Challan issue, CSRF-safe simulated payment, replay and void routes.
due_date = future_date(15)
challan_data = {'user_id': customer_id, 'vehicle_application_id': '', 'offense': 'HTTP integration offense', 'location': 'HTTP Demo Road', 'amount': '111.11', 'due_date': due_date, 'admin_note': 'HTTP integration'}
issued = admin.post('admin-new-challan', challan_data)
challan_id = params(issued.headers['Location'])['id']
challan_details = admin.follow(issued)
challan_reference = reference(challan_details, 'C')
ok(bool(challan_reference), 'Administrator challan form creates a reference', challan_details)
payment_page = customer.get(f'challan-details&id={challan_id}')
payment_token = input_value(soup(payment_page), 'client_reference')
ok(bool(re.fullmatch(r'[a-f0-9]{32}', payment_token)), 'Payment form contains a 32-character client token')
payment_data = {'id': challan_id, 'client_reference': payment_token, 'method': 'simulated_upi', 'confirm_simulation': '1', 'csrf_token': 'f' * 64}
customer.post('pay-challan', payment_data, 419)
payment_page = customer.get(f'challan-details&id={challan_id}')
payment_data['csrf_token'] = customer.token
paid = customer.post('pay-challan', payment_data)
paid_details = customer.follow(paid)
ok('SIMULATED PAYMENT COMPLETE' in paid_details.text and 'RTO-RCPT-' in paid_details.text, 'Customer payment route issues one simulated receipt', paid_details)
replayed = customer.post('pay-challan', payment_data)
replayed_details = customer.follow(replayed)
ok('already processed' in replayed_details.text and len(soup(replayed_details).select('.receipt-card')) == 1, 'HTTP payment replay remains idempotent', replayed_details)

second_challan = admin.post('admin-new-challan', dict(challan_data, offense='HTTP void offense', amount='100.00'))
second_challan_id = params(second_challan.headers['Location'])['id']
admin.follow(second_challan)
voided = admin.post('admin-void-challan', {'id': second_challan_id, 'admin_note': 'HTTP integration void'})
void_details = admin.follow(voided)
ok('Void' in void_details.text, 'Administrator can void an unpaid challan', void_details)
customer.get(f'challan-details&id={second_challan_id}')
void_payment = customer.post('pay-challan', {'id': second_challan_id, 'client_reference': secrets.token_hex(16), 'method': 'simulated_upi', 'confirm_simulation': '1'})
void_payment_details = customer.follow(void_payment)
ok('void challan cannot be paid' in void_payment_details.text.lower(), 'Void challan payment is rejected through HTTP', void_payment_details)

# Support inbox, settings, suspension/reactivation and CSV export.
messages = admin.get('admin-messages')
message_link = next((link for link in soup(messages).select('a.inbox-item') if subject in link.get_text(' ', strip=True)), None)
ok(message_link is not None, 'Public contact message reaches the admin inbox', messages)
ok('<b>subject</b>' not in messages.text, 'Support message HTML is escaped', messages)
message_id = params(message_link['href'])['id']
updated_message = admin.post('admin-update-message', {'id': message_id, 'status': 'resolved', 'admin_note': 'Resolved in HTTP integration'})
message_details = admin.follow(updated_message)
ok('Resolved in HTTP integration' in message_details.text and 'Resolved' in message_details.text, 'Administrator can resolve a support message', message_details)
missing_message = admin.post('admin-update-message', {'id': 999999, 'status': 'resolved', 'admin_note': ''})
missing_details = admin.follow(missing_message)
ok('Support message not found' in missing_details.text, 'Missing support message reports an error', missing_details)

admin.get('admin-settings')
invalid_settings = admin.post('admin-update-settings', {'office_name': 'RTO HTTP Office', 'support_email': 'support@rtoconnect.local', 'slot_capacity': '0', 'booking_horizon': '15'})
settings = admin.follow(invalid_settings)
ok('Capacity must be' in settings.text, 'Invalid office capacity is rejected', settings)
admin.get('admin-settings')
valid_settings = admin.post('admin-update-settings', {'office_name': 'RTO HTTP Office', 'support_email': 'support@rtoconnect.local', 'slot_capacity': '3', 'booking_horizon': '15'})
settings = admin.follow(valid_settings)
ok('RTO HTTP Office' in settings.text and 'value="15"' in settings.text, 'Administrator settings persist', settings)
customer.get('book-appointment')
outside_horizon = customer.post('book-appointment', dict(booking_data, appointment_date=future_date(20), start_time='14:00:00'), 422)
ok('booking window' in outside_horizon.text, 'Booking horizon is enforced by the HTTP form', outside_horizon)

suspended_update = admin.post('admin-update-customer', {'id': customer_id, 'status': 'suspended'})
admin.follow(suspended_update)
customer.get('dashboard', 302)
customer.get('login')
blocked_login = customer.post('login', {'email': email, 'password': password}, 422)
ok('suspended' in blocked_login.text.lower(), 'Newly suspended customer cannot sign in', blocked_login)
reactivated = admin.post('admin-update-customer', {'id': customer_id, 'status': 'active'})
admin.follow(reactivated)
customer.login(email, password, 'dashboard')

csv_response = admin.get('admin-export-report')
ok('text/csv' in csv_response.headers.get('Content-Type', '') and 'Reference' in csv_response.text, 'Administrator CSV export contains application data', csv_response)
admin.get('admin-dashboard')
admin.post('logout', {})

print(f'\n{checks} HTTP workflow checks passed.')
