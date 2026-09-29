#!/usr/bin/env python3
"""Refresh test/fixtures/*.json from a running development API (docs/mobile/TESTING.md).

    LIVE_API_BASE_URL=http://localhost:8080/api/v1 LIVE_LOGIN=customer@demo.local LIVE_PASSWORD=... \
        python3 tool/capture_fixtures.py

Needs the demo data (DemoDataSeeder + DemoOrderScenariosSeeder). Credentials come
from the environment only; tokens are never written to the fixtures.
"""
import json
import os
import pathlib
import sys
import urllib.error
import urllib.request

BASE = os.environ.get('LIVE_API_BASE_URL', 'http://localhost:8080/api/v1').rstrip('/')
OUT = pathlib.Path(__file__).resolve().parent.parent / 'test' / 'fixtures'
# A made-up FCM token for the device fixture (never a real one).
DEVICE_TOKEN = 'fixture-capture-device-token-0001'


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

    open_orders = call('GET', '/customer/orders?state=open', token=token)[1]['data']['items']
    closed_orders = call('GET', '/customer/orders?state=closed', token=token)[1]['data']['items']
    by_state = {}
    for order in open_orders + closed_orders:
        by_state.setdefault((order['status'], order['awaiting_final_confirmation'], order['payment_state']), order['id'])

    def first(predicate):
        return next(i for (s, a, p), i in by_state.items() if predicate(s, a, p))

    captures = [
        ('me', 'GET', '/auth/me', None, True),
        ('profile', 'GET', '/customer/profile', None, True),
        ('addresses', 'GET', '/customer/addresses', None, True),
        ('factories_page', 'GET', '/factories?per_page=5', None, False),
        ('factory_1', 'GET', '/factories/1', None, False),
        ('factories_nearby', 'GET', '/factories/nearby?latitude=41.30&longitude=69.24&radius_km=20', None, False),
        ('estimate_factory_1', 'POST', '/factories/1/estimate',
         {'items': [{'service_id': 1, 'length': '3.60', 'width': '2.20'}, {'service_id': 4}, {'service_id': 5}]}, False),
        ('estimate_minimum', 'POST', '/factories/1/estimate', {'items': [{'service_id': 1, 'length': '1.00', 'width': '1.50'}]}, False),
        ('orders_open', 'GET', '/customer/orders?state=open', None, True),
        ('orders_closed', 'GET', '/customer/orders?state=closed', None, True),
        ('order_awaiting', 'GET', f'/customer/orders/{first(lambda s, a, p: a)}', None, True),
        ('order_washing', 'GET', f'/customer/orders/{first(lambda s, a, p: s == "washing")}', None, True),
        ('order_overpaid', 'GET', f'/customer/orders/{first(lambda s, a, p: p == "overpaid")}', None, True),
        ('order_completed', 'GET', f'/customer/orders/{first(lambda s, a, p: s == "completed")}', None, True),
        ('order_cancelled', 'GET', f'/customer/orders/{first(lambda s, a, p: s == "cancelled")}', None, True),
        ('order_pending', 'GET', f'/customer/orders/{first(lambda s, a, p: s == "pending")}', None, True),
        ('notifications', 'GET', '/customer/notifications?per_page=10', None, True),
        ('error_validation', 'POST', '/customer/factories/1/orders', {'items': [{'service_id': 1, 'length': 'abc', 'width': '2'}], 'total': 1}, True),
        ('error_not_found', 'GET', '/customer/orders/999999', None, True),
        ('error_rule', 'POST', f'/customer/orders/{first(lambda s, a, p: s == "completed")}/cancel', {'reason': 'Too late now'}, True),
        # Phase 13: stored notifications (needs recent order events, e.g. an
        # order taken to "final priced" and a payment) and a push device —
        # the device goes with this session at logout.
        ('stored_notifications', 'GET', '/notifications?per_page=10', None, True),
        ('notifications_unread_count', 'GET', '/notifications/unread-count', None, True),
        ('device_registered', 'POST', '/devices', {'token': DEVICE_TOKEN, 'platform': 'android', 'locale': 'ru'}, True),
    ]
    stored = call('GET', '/notifications?per_page=10', token=token)[1]['data']['items']
    unread = [n for n in stored if n['read_at'] is None]
    if unread:
        captures.append(('notification_read', 'POST', f"/notifications/{unread[-1]['id']}/read", None, True))
    for name, method, path, body, auth in captures:
        status, response = call(method, path, body, token if auth else None)
        text = json.dumps(response, ensure_ascii=False, indent=1)
        if token in text or DEVICE_TOKEN in text or 'X-Amz-Signature' in text:
            sys.exit(f'{name}: refusing to store a token or signed URL')
        (OUT / f'{name}.json').write_text(text + '\n')
        print(name, status)
    call('POST', '/auth/logout', token=token)


if __name__ == '__main__':
    main()
