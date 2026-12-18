#!/usr/bin/env python3
"""Chromium route, responsive, accessibility and interaction checks.

Usage: PLAYWRIGHT_BROWSERS_PATH=/path/to/browsers BASE_URL=http://127.0.0.1:8086/ python3 tests/browser_checks.py
Optional: SCREENSHOT_DIR=/path/to/screenshots
Run against a fresh disposable installation.
"""
import os
from datetime import datetime, timedelta
from pathlib import Path
from urllib.parse import urljoin

from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:8086/')
if not BASE.endswith('/'):
    BASE += '/'
SCREENSHOTS = Path(os.environ.get('SCREENSHOT_DIR', '')) if os.environ.get('SCREENSHOT_DIR') else None
if SCREENSHOTS:
    SCREENSHOTS.mkdir(parents=True, exist_ok=True)
failures = []
passes = 0
console_errors = []


def check(condition, label, detail=''):
    global passes
    if not condition:
        failures.append(label + (': ' + detail if detail else ''))
        print('FAIL', label, detail)
    else:
        passes += 1
        print('PASS', label)


def url(route):
    return urljoin(BASE, 'index.php?r=' + route)


def watch(page, label):
    page.on('console', lambda message: console_errors.append(f'{label} console {message.type}: {message.text}') if message.type == 'error' else None)
    page.on('pageerror', lambda error: console_errors.append(f'{label} pageerror: {error}'))


def audit(page, route, width):
    label = f'{route} at {width}px'
    try:
        page.wait_for_load_state('networkidle')
        result = page.evaluate('''() => {
          const visible = el => { const style = getComputedStyle(el); return style.display !== 'none' && style.visibility !== 'hidden' && el.getClientRects().length > 0; };
          const fields = [...document.querySelectorAll('input:not([type=hidden]), select, textarea')].filter(visible);
          const unnamed = el => !(el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.getAttribute('title') || el.textContent.trim() || (el.querySelector('img[alt]:not([alt=""])')?.alt || ''));
          const ids = [...document.querySelectorAll('[id]')].map(el => el.id);
          return {
            viewport: innerWidth,
            scroll: document.documentElement.scrollWidth,
            duplicates: ids.filter((id, index) => ids.indexOf(id) !== index),
            missingAlt: [...document.images].filter(img => !img.hasAttribute('alt')).map(img => img.src),
            unlabeled: fields.filter(el => !el.labels.length && !el.getAttribute('aria-label') && !el.getAttribute('aria-labelledby')).map(el => el.name || el.id || el.tagName),
            unnamedButtons: [...document.querySelectorAll('button')].filter(el => visible(el) && unnamed(el)).map(el => el.outerHTML.slice(0, 180)),
            unnamedLinks: [...document.querySelectorAll('a')].filter(el => visible(el) && unnamed(el)).map(el => el.outerHTML.slice(0, 180)),
            brokenText: document.body.innerText.includes('Fatal error') || document.body.innerText.includes('Undefined variable')
          };
        }''')
        check(result['scroll'] <= result['viewport'] + 1, label + ' has no page overflow', str(result))
        check(not result['duplicates'], label + ' has no duplicate IDs', str(result['duplicates']))
        check(not result['missingAlt'], label + ' images have alt attributes', str(result['missingAlt']))
        check(not result['unlabeled'], label + ' fields have labels', str(result['unlabeled']))
        check(not result['unnamedButtons'], label + ' buttons have accessible names', str(result['unnamedButtons']))
        check(not result['unnamedLinks'], label + ' links have accessible names', str(result['unnamedLinks']))
        check(not result['brokenText'], label + ' has no PHP error text')
    except Exception as error:
        failures.append(label + ' audit exception: ' + str(error))
        print('FAIL', label, error)


def open_route(page, route, width, label):
    page.set_viewport_size({'width': width, 'height': 900 if width > 640 else 844})
    response = page.goto(url(route), wait_until='domcontentloaded', timeout=20000)
    check(response and response.status == 200, f'{label} {route} at {width}px returns 200', str(response.status if response else 'no response'))
    audit(page, label + ' ' + route, width)


def login(page, email, password, destination):
    page.goto(url('login'))
    page.locator('#email').fill(email)
    page.locator('#password').fill(password)
    page.locator('button[type=submit]').click()
    page.wait_for_url('**r=' + destination + '**')
    page.wait_for_load_state('networkidle')


def future_date(days):
    value = datetime.now() + timedelta(days=days)
    if value.weekday() == 6:
        value += timedelta(days=1)
    return value.strftime('%Y-%m-%d')


public_routes = ['home', 'services', 'track', 'contact', 'login', 'register']
customer_routes = [
    'dashboard', 'applications', 'application-details&type=vehicle&id=2',
    'application-details&type=licence&id=2', 'vehicle-application', 'licence-application',
    'appointments', 'book-appointment', 'challans', 'challan-details&id=1',
    'vehicles', 'licences', 'profile', 'notifications',
]
admin_routes = [
    'admin-dashboard', 'admin-applications', 'admin-application&type=vehicle&id=2',
    'admin-appointments', 'admin-customers', 'admin-customer&id=2', 'admin-vehicles',
    'admin-licences', 'admin-challans', 'admin-new-challan', 'admin-challan-details&id=1',
    'admin-messages', 'admin-messages&id=1', 'admin-reports', 'admin-settings',
    'admin-activity', 'profile', 'notifications',
]

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(headless=True, args=['--no-sandbox'])
    public_context = browser.new_context(viewport={'width': 1440, 'height': 1000})
    customer_context = browser.new_context(viewport={'width': 1440, 'height': 1000})
    admin_context = browser.new_context(viewport={'width': 1440, 'height': 1000})
    public = public_context.new_page()
    customer = customer_context.new_page()
    admin = admin_context.new_page()
    watch(public, 'public')
    watch(customer, 'customer')
    watch(admin, 'admin')

    login(customer, 'arav@example.com', 'Customer@123', 'dashboard')
    login(admin, 'admin@rtoconnect.local', 'Admin@123', 'admin-dashboard')

    for route in public_routes:
        for width in (390, 1440):
            open_route(public, route, width, 'public')
    for route in customer_routes:
        for width in (390, 1440):
            open_route(customer, route, width, 'customer')
    for route in admin_routes:
        for width in (390, 1440):
            open_route(admin, route, width, 'admin')

    for width in (320, 768, 1024):
        for route in ('home', 'login'):
            open_route(public, route, width, 'public edge')
        for route in ('dashboard', 'application-details&type=vehicle&id=2', 'book-appointment', 'challan-details&id=1'):
            open_route(customer, route, width, 'customer edge')
        for route in ('admin-dashboard', 'admin-application&type=vehicle&id=2', 'admin-new-challan', 'admin-reports'):
            open_route(admin, route, width, 'admin edge')

    # Final screens are captured before interaction tests mutate demo records.
    if SCREENSHOTS:
        for page, route, width, name in [
            (public, 'home', 1440, 'rto-home-desktop.png'),
            (customer, 'dashboard', 1440, 'rto-customer-dashboard.png'),
            (admin, 'admin-dashboard', 1440, 'rto-admin-dashboard.png'),
            (public, 'home', 390, 'rto-home-mobile.png'),
            (customer, 'dashboard', 390, 'rto-customer-mobile.png'),
            (admin, 'admin-dashboard', 390, 'rto-admin-mobile.png'),
        ]:
            page.set_viewport_size({'width': width, 'height': 1000 if width > 640 else 844})
            page.goto(url(route), wait_until='networkidle')
            page.screenshot(path=str(SCREENSHOTS / name), full_page=True)
        check(True, 'Final desktop and mobile screenshots captured')

    # Public mobile menu, account actions, outside close and Escape.
    public.set_viewport_size({'width': 390, 'height': 844})
    public.goto(url('home'), wait_until='networkidle')
    menu = public.locator('[data-public-menu]')
    menu.click()
    check(menu.get_attribute('aria-expanded') == 'true' and public.locator('[data-public-nav]').is_visible(), 'Mobile public menu opens')
    check(public.locator('.public-nav-account a[href*="r=login"]').is_visible() and public.locator('.public-nav-account a[href*="r=register"]').is_visible(), 'Mobile menu exposes sign-in and registration')
    public.keyboard.press('Escape')
    check(menu.get_attribute('aria-expanded') == 'false' and not public.locator('[data-public-nav]').is_visible(), 'Escape closes the public menu')
    menu.click()
    public.mouse.click(8, 600)
    check(menu.get_attribute('aria-expanded') == 'false', 'Outside click closes the public menu')
    menu.click()
    public.locator('.public-nav-account a[href*="r=login"]').click()
    public.wait_for_url('**r=login**')
    check(True, 'Mobile account link reaches login')

    # Demo quick-fill and password visibility.
    public.locator('[data-demo-email]').first.click()
    check(public.locator('#email').input_value() == 'arav@example.com' and public.locator('#password').input_value() == 'Customer@123', 'Demo quick-fill populates both credentials')
    toggle = public.locator('[data-password-toggle]').first
    toggle.click()
    check(public.locator('#password').get_attribute('type') == 'text', 'Password toggle reveals the password')
    toggle.click()
    check(public.locator('#password').get_attribute('type') == 'password', 'Password toggle hides the password again')

    # Tracking sample uses a real GET submission.
    public.goto(url('track'), wait_until='networkidle')
    public.locator('[data-fill-reference="RTO-V-DEMO1002"]').click()
    public.wait_for_url('**reference=RTO-V-DEMO1002**')
    public.wait_for_load_state('networkidle')
    check('RTO-V-DEMO1002' in public.locator('body').inner_text() and 'Submitted' in public.locator('body').inner_text(), 'Tracking sample fills and submits the reference')

    # Contact flash can be dismissed without inline JavaScript.
    public.goto(url('contact'), wait_until='networkidle')
    public.locator('#name').fill('Browser Check')
    public.locator('#email').fill('browser@example.com')
    public.locator('#subject').fill('Browser interaction check')
    public.locator('#message').fill('This message verifies the local support form and dismissible flash message.')
    public.locator('button[type=submit]').click()
    public.wait_for_load_state('networkidle')
    dismiss = public.locator('[data-dismiss]').first
    check(dismiss.count() == 1, 'Contact success flash is rendered')
    if dismiss.count():
        dismiss.click()
        check(public.locator('[data-dismiss]').count() == 0, 'Flash dismiss button removes the alert')

    # Customer off-canvas navigation, Escape, close button and overlay.
    customer.set_viewport_size({'width': 390, 'height': 844})
    customer.goto(url('dashboard'), wait_until='networkidle')
    sidebar_open = customer.locator('[data-sidebar-open]')
    sidebar_open.click()
    check(customer.locator('body').evaluate("el => el.classList.contains('sidebar-open')") and customer.locator('.sidebar').is_visible(), 'Customer mobile sidebar opens')
    customer.keyboard.press('Escape')
    customer.locator('.sidebar').wait_for(state='hidden')
    check(not customer.locator('body').evaluate("el => el.classList.contains('sidebar-open')") and not customer.locator('.sidebar').is_visible(), 'Escape closes and hides the customer sidebar')
    sidebar_open.click()
    customer.locator('[data-sidebar-close]').last.click()
    check(not customer.locator('body').evaluate("el => el.classList.contains('sidebar-open')"), 'Sidebar close button works')
    sidebar_open.click()
    customer.locator('.sidebar-overlay').click(position={'x': 370, 'y': 500})
    check(not customer.locator('body').evaluate("el => el.classList.contains('sidebar-open')"), 'Sidebar overlay click works')

    # Date change refreshes availability through the GET form.
    customer.goto(url('book-appointment'), wait_until='networkidle')
    date = future_date(3)
    date_input = customer.locator('[data-date-input]')
    date_input.fill(date)
    date_input.press('Tab')
    customer.wait_for_url('**date=' + date + '**')
    customer.wait_for_load_state('networkidle')
    check(customer.locator('[data-date-input]').input_value() == date, 'Appointment date change refreshes slot availability')

    # Administrator vehicle options follow the selected customer.
    admin.goto(url('admin-new-challan'), wait_until='networkidle')
    vehicle_option = admin.locator('[data-challan-vehicle] option[value="1"]')
    check(vehicle_option.evaluate('el => el.disabled'), 'Vehicle options are disabled before customer selection')
    admin.locator('[data-challan-customer]').select_option('2')
    check(not vehicle_option.evaluate('el => el.disabled'), 'Owned vehicle becomes available for its customer')
    admin.locator('[data-challan-customer]').select_option('3')
    check(vehicle_option.evaluate('el => el.disabled'), 'Another customer cannot select the vehicle in the form')

    # Confirmation cancellation must not submit; acceptance must submit once.
    admin.goto(url('admin-application&type=vehicle&id=2'), wait_until='networkidle')
    admin.locator('#decision').select_option('in_review')
    admin.once('dialog', lambda dialog: dialog.dismiss())
    admin.locator('.review-card button[type=submit]').click()
    admin.wait_for_timeout(350)
    check('Submitted' in admin.locator('.page-heading').inner_text(), 'Dismissing review confirmation prevents submission')
    admin.once('dialog', lambda dialog: dialog.accept())
    admin.locator('.review-card button[type=submit]').click()
    admin.wait_for_load_state('networkidle')
    check('In Review' in admin.locator('.page-heading').inner_text(), 'Accepting review confirmation submits the decision')

    # Customer cancellation confirmation and error-page history navigation.
    customer.set_viewport_size({'width': 1440, 'height': 1000})
    customer.goto(url('appointments'), wait_until='networkidle')
    cancel_button = customer.locator('form[action*="cancel-appointment"] button[type=submit]').first
    customer.once('dialog', lambda dialog: dialog.dismiss())
    cancel_button.click()
    customer.wait_for_timeout(350)
    check('Confirmed' in customer.locator('body').inner_text(), 'Dismissing appointment cancellation prevents submission')
    customer.once('dialog', lambda dialog: dialog.accept())
    cancel_button.click()
    customer.wait_for_load_state('networkidle')
    check('cancelled and its slot was released' in customer.locator('body').inner_text(), 'Accepting appointment cancellation submits and releases the slot')

    customer.goto(url('dashboard'), wait_until='networkidle')
    customer.goto(url('application-details&type=invalid&id=1'), wait_until='networkidle')
    check(customer.locator('[data-history-back]').count() == 1, 'Validation error provides a history navigation control')
    customer.locator('[data-history-back]').click()
    customer.wait_for_url('**r=dashboard**')
    check(True, 'Error-page history control returns to the previous page')

    unexpected_console = [error for error in console_errors if 'status of 422' not in error]
    check(not unexpected_console, 'No unexpected browser console or JavaScript errors', '\n'.join(unexpected_console))
    browser.close()

print(f'\n{passes} browser checks passed; {len(failures)} failures.')
if failures:
    print('\nFAILURES:')
    for failure in failures:
        print('-', failure)
    raise SystemExit(1)
