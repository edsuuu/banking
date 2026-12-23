"""Tabelas de empréstimo calculadas fora do sistema, com decimal, para o PHPUnit comparar ao centavo.

    python3 tests/fixtures/loans/gerar.py
"""
import json
from calendar import monthrange
from datetime import date
from decimal import ROUND_FLOOR, ROUND_HALF_UP, Decimal, getcontext
from pathlib import Path

getcontext().prec = 60
CENT = Decimal('0.01')


def cents(value, rounding=ROUND_HALF_UP):
    return value.quantize(CENT, rounding=rounding)


def due(start, months):
    year, month = divmod(start.month - 1 + months, 12)
    year, month = start.year + year, month + 1
    return date(year, month, min(start.day, monthrange(year, month)[1]))


def annual_cost(received, flows):
    low, high = Decimal(0), Decimal(100)
    for _ in range(150):
        middle = (low + high) / 2
        present = sum(value / (1 + middle) ** (Decimal(days) / 365) for days, value in flows)
        low, high = (middle, high) if present > received else (low, middle)
    return cents(low * 100)


def table(system, principal, rate, count, start):
    balance, rows = principal, []
    price = cents(principal * rate / (1 - (1 + rate) ** -count))
    for number in range(1, count + 1):
        interest = cents(balance * rate)
        amortization = price - interest if system == 'price' else cents(principal / count, ROUND_FLOOR)
        amortization = balance if number == count else amortization
        balance -= amortization
        rows.append((number, due(start, number), amortization, interest, balance))
    daily = sum(row[2] * min((row[1] - start).days, 365) for row in rows) * Decimal('0.000082')
    additional = principal * Decimal('0.0038')
    iof = cents(daily + additional)
    flows = [((row[1] - start).days, row[2] + row[3]) for row in rows]
    return {
        'system': system,
        'principal_cents': int(principal * 100),
        'monthly_rate_ppm': int(rate * 1000000),
        'contracted_on': start.isoformat(),
        'iof_cents': int(iof * 100),
        'iof_additional_cents': int(cents(additional) * 100),
        'effective_cost': str(annual_cost(principal - iof, flows)),
        'rows': [[number, day.isoformat(), int(amortization * 100), int(interest * 100), int(left * 100)] for number, day, amortization, interest, left in rows],
    }


folder = Path(__file__).parent
CASES = [
    ('10000', '0.029', 12, date(2026, 12, 23)),
    ('10000', '0.029', 24, date(2026, 12, 23)),
    ('7345.67', '0.0199', 7, date(2027, 1, 31)),
]
for principal, rate, count, start in CASES:
    for system in ('price', 'sac'):
        data = table(system, Decimal(principal), Decimal(rate), count, start)
        lines = ',\n'.join('        ' + json.dumps(row) for row in data.pop('rows'))
        head = json.dumps(data, indent=4)[:-2]
        (folder / f'{system}-{count}x.json').write_text(f'{head},\n    "rows": [\n{lines}\n    ]\n}}\n')
