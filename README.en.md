# banking

A bank you can take apart to learn from. Accounts, statements, transfers, withdrawals, Pix, loans, debt settlements, a simulated credit card and consórcio (a Brazilian group-purchase plan), plus the bank's own side: account blocks, fraud screening, disputes and an audit trail. Built with Laravel and Livewire. The interface is in Brazilian Portuguese and calls itself FinPay.

Every cent goes through a double-entry ledger: each operation sums to zero, a customer balance never goes negative and a written entry never changes.

> **For study only.** It does not connect to the real Pix network, the Central Bank or any bank. People, documents and amounts are made up. Do not use it with real money.

## Run it

You need PHP 8.4, Composer 2 and Node 24.

```bash
git clone https://github.com/edsuuu/banking.git
cd banking
composer setup
php artisan db:seed   # optional sample people
php artisan serve
```

Open `http://127.0.0.1:4500`, sign up and use the simulator on the account page to receive a deposit.

`composer check` runs style, static analysis and tests. `composer corrida` makes real processes compete for the same balance. `php artisan bank:audit` checks the whole ledger and the audit trail.

With the sample people loaded, sign in as `operadora@example.com` (password `password`) to see the bank's side at `/operador`: account blocks, held operations, disputed Pix and card purchases, the audit trail and a health screen. `php artisan bank:operator someone@example.com` gives that role to an existing user.

## Tested on

SQLite and PostgreSQL 18, on macOS and Linux. MySQL 8.4, on Linux. Not tested on Windows.

## Known limits

The full list is in the [Portuguese README](README.md#limites-conhecidos). The main ones: static Pix QR codes only, fixed fraud rules, no card interest, no early loan payoff, no late fees on consórcio installments, no strict CSP, and balances from the old wallet table are not imported.

## License

[MIT](LICENSE). Third-party fonts and icons are listed in [`NOTICE`](NOTICE).
