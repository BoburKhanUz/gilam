#!/usr/bin/env python3
"""Refresh test/fixtures/*.json from a running development API
(docs/mobile/organization/TESTING.md "Contract fixtures").

    LIVE_API_BASE_URL=http://localhost:8080/api/v1 LIVE_LOGIN=owner@demo.local LIVE_PASSWORD=... \
        python3 tool/capture_fixtures.py

Needs the demo data (DemoDataSeeder + DemoOrderScenariosSeeder) and a factory
owner login. Read-only: GET requests plus one price preview and one refused
refund (both store nothing). Credentials come from the environment only; tokens are never
written to the fixtures.
"""
import json
import os
import pathlib
import sys
import urllib.error
import urllib.request

BASE = os.environ.get('LIVE_API_BASE_URL', 'http://localhost:8080/api/v1').rstrip('/')
OUT = pathlib.Path(__file__).resolve().parent.parent / 'test' / 'fixtures'


def call(method, path, body=None, token=None):
    headers = {'Accept': 'application/json', 'Content-Type': 'application/json'}
    if token:
        headers['Authorization'] = 'Bearer ' + token
    request = urllib.request.Request(BASE + path, method=method, headers=headers,
                                     data=None if body is None else json.dumps(body).encode())
    try:
        with urllib.request.urlopen(request) as response:
            return response.status, json.loads(response.read())
    except urllib.error.HTTPError as error:
        return error.code, json.loads(error.read())


def main():
    login, password = os.environ.get('LIVE_LOGIN'), os.environ.get('LIVE_PASSWORD')
    if not login or not password:
        sys.exit('Set LIVE_LOGIN and LIVE_PASSWORD.')
    status, body = call('POST', '/auth/login', {'login': login, 'password': password, 'device_name': 'fixture capture'})
    if status != 200:
        sys.exit(f'login failed: {status}')
    token = body['data']['token']['access_token']

    orders = call('GET', '/organization/orders?per_page=50', token=token)[1]['data']['items']
    by_state = {}
    for order in orders:
        key = 'awaiting' if order['awaiting_final_confirmation'] else order['status']
        by_state.setdefault(key, order['id'])
    customers = call('GET', '/organization/customers?per_page=50', token=token)[1]['data']['items']
    customer = max(customers, key=lambda c: c['orders_count'])['id']
    services = call('GET', '/organization/services?per_page=50', token=token)[1]['data']['items']
    main_sqm = next(s for s in services if s['pricing_unit'] == 'sqm' and s['is_active'])['id']
    employees = call('GET', '/organization/employees?per_page=50', token=token)[1]['data']['items']
    credit = call('GET', '/organization/orders?payment_state=overpaid&per_page=1', token=token)[1]['data']['items']
    expenses = call('GET', '/organization/expenses?per_page=1', token=token)[1]['data']['items']

    captures = [
        ('me', 'GET', '/auth/me', None),
        ('context', 'GET', '/organization/context', None),
        ('summary', 'GET', '/organization/orders/summary', None),
        ('orders_page', 'GET', '/organization/orders?per_page=20', None),
        ('orders_attention_acceptance', 'GET', '/organization/orders?attention=needs_acceptance', None),
        ('customers_page', 'GET', '/organization/customers?per_page=20', None),
        ('customer', 'GET', f'/organization/customers/{customer}', None),
        ('customer_statistics', 'GET', f'/organization/customers/{customer}/statistics', None),
        ('customer_orders', 'GET', f'/organization/customers/{customer}/orders?per_page=10', None),
        ('customer_payments', 'GET', f'/organization/customers/{customer}/payments?per_page=10', None),
        ('services_page', 'GET', '/organization/services?per_page=100', None),
        ('service', 'GET', f'/organization/services/{main_sqm}', None),
        ('service_prices', 'GET', f'/organization/services/{main_sqm}/prices', None),
        ('employees_page', 'GET', '/organization/employees?per_page=50', None),
        ('permissions_catalogue', 'GET', '/organization/permissions', None),
        ('profile', 'GET', '/organization/profile', None),
        ('settings', 'GET', '/organization/settings', None),
        ('working_hours', 'GET', '/organization/settings/working-hours', None),
        ('dashboard', 'GET', '/organization/dashboard', None),
        ('journal', 'GET', '/organization/payments?per_page=20', None),
        # Phase 10 — finance & analytics
        ('dashboard_month', 'GET', '/organization/dashboard?period=month', None),
        ('journal_month', 'GET', '/organization/payments?period=month&per_page=20', None),
        ('expenses_page', 'GET', '/organization/expenses?period=year&per_page=20', None),
        ('analytics_trend', 'GET', '/organization/analytics/trend?period=month', None),
        ('analytics_services', 'GET', '/organization/analytics/services?period=year', None),
        ('analytics_customers', 'GET', '/organization/analytics/customers?period=year', None),
        # A refund the server refuses (the pending order holds no credit): stores nothing.
        ('error_no_credit', 'POST', f"/organization/orders/{by_state['pending']}/refunds", {'amount': 1, 'method': 'cash'}),
        ('activity_customers', 'GET', '/organization/activity?actor=customer&per_page=30', None),
        ('pricing_preview', 'POST', '/organization/pricing/preview',
         {'items': [{'service_id': main_sqm, 'length': '3.60', 'width': '2.20'}]}),
        ('error_not_found', 'GET', '/organization/orders/999999', None),
        ('error_validation', 'GET', '/organization/orders?attention=everything', None),
    ]
    if employees:
        captures.append(('employee', 'GET', f"/organization/employees/{employees[0]['id']}", None))
    if credit:
        captures.append(('order_credit', 'GET', f"/organization/orders/{credit[0]['id']}", None))
        captures.append(('order_credit_payments', 'GET', f"/organization/orders/{credit[0]['id']}/payments", None))
    if expenses:
        captures.append(('expense', 'GET', f"/organization/expenses/{expenses[0]['id']}", None))
    for state, order_id in by_state.items():
        captures.append((f'order_{state}', 'GET', f'/organization/orders/{order_id}', None))
        captures.append((f'order_{state}_payments', 'GET', f'/organization/orders/{order_id}/payments', None))

    OUT.mkdir(parents=True, exist_ok=True)
    for name, method, path, body in captures:
        status, response = call(method, path, body, token)
        (OUT / f'{name}.json').write_text(json.dumps(response, ensure_ascii=False, indent=2) + '\n')
        print(f'{status} {name}')
    call('POST', '/auth/logout', token=token)


if __name__ == '__main__':
    main()
