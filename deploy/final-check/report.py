"""Renders a run's results.json as markdown tables, one per scenario.

    python3 -I report.py <results.json> [--api-only]
"""
import json
import sys

TITLES = {
    'S0': 'S0 — Super Admin: two-factor, plan, factory',
    'S1': 'S1 — Owner sets up the factory',
    'S2': 'S2 — Customer: register → nearby → order',
    'S3': 'S3 — Employee: accept → measure → add services → final price',
    'S4': 'S4 — Customer confirms the final price',
    'S5': 'S5 — Employee: washing → payments → delivery → completed',
    'S6': 'S6 — Customer: track, notifications; a second order declined',
    'S7': 'S7 — Owner: customers, a debt, expenses, figures, prices, subscription, employees',
    'S8': 'S8 — Super Admin: sign-in with the code, figures, subscription payment, plans, audit, suspension',
    'S9': 'S9 — Everyone: languages, an outage, tenant isolation, sign-out; the ledgers',
    'X': 'The production stack around the journey',
}
MARK = {'pass': '✅ pass', 'finding': '⚠️ finding', 'fail': '❌ fail'}


def cell(text):
    text = (text or '').replace(' ()', '')  # an empty refusal code
    return text.replace('|', '\\|').replace('\n', ' ').strip() or '—'


def main():
    path = sys.argv[1]
    api_only = '--api-only' in sys.argv
    results = json.load(open(path, encoding='utf-8'))
    groups = {}
    for r in results:
        key = 'X' if r['id'].startswith('X') else r['id'].split('.')[0]
        groups.setdefault(key, []).append(r)
    for key in sorted(groups, key=lambda k: (k == 'X', int(k[1:]) if k[1:].isdigit() else 0)):
        print(f'\n#### {TITLES.get(key, key)}\n')
        if api_only:
            print('| Step | | Result | API | SQL / logs |')
            print('|---|---|---|---|---|')
        else:
            print('| Step | | Result | Screen | API | SQL |')
            print('|---|---|---|---|---|---|')
        for r in groups[key]:
            title = cell(r['title'])
            res = MARK.get(r['result'], r['result'])
            sql = cell(r.get('sql'))
            if r.get('note'):
                sql = f"{sql} · {cell(r['note'])}" if sql != '—' else cell(r['note'])
            if api_only:
                print(f"| {r['id']} | {title} | {res} | {cell(r.get('api'))} | {sql} |")
            else:
                print(f"| {r['id']} | {title} | {res} | {cell(r.get('ui'))} | {cell(r.get('api'))} | {sql} |")
    findings = [r for r in results if r['result'] == 'finding']
    fails = [r for r in results if r['result'] == 'fail']
    print(f"\n<!-- {len(results)} steps: {sum(r['result'] == 'pass' for r in results)} pass, {len(findings)} finding, {len(fails)} fail -->")


main()
