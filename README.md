# M-Pesa STK Push Payment Module

A complete M-Pesa payment integration built with Laravel, React, Inertia.js, Tailwind CSS, PostgreSQL, and the Safaricom Daraja API.

The application provides a responsive customer checkout, persistent payment records, server-initiated STK Push requests, callback reconciliation, status polling, and an authenticated transactions dashboard for reviewing and rechecking payments.

![M-Pesa STK Push Payment Module Screenshot](public/images/screenshots/img.png)

## Features

### Customer payment experience

- Responsive M-Pesa checkout page
- Kenyan mobile number normalization
- STK Push prompts on Safaricom-compatible devices
- Preset and custom payment amounts
- Real-time payment status polling
- SweetAlert2 success, warning, and error dialogs
- Retry support for unsuccessful payments
- Secure, standalone checkout layout

### Payment management

- Server-side payment transaction listing
- Search by:
    - Internal reference
    - M-Pesa receipt number
    - Checkout Request ID
    - Merchant Request ID
    - Mobile number
    - Transaction ID
    - User ID
- Status filtering
- Pagination with configurable page sizes
- Desktop table and mobile card layouts
- Transaction detail drawer
- Payment summary statistics
- Manual Safaricom recheck from the transactions dashboard

### Backend payment workflow

- Stores transactions before calling Daraja
- Tracks M-Pesa merchant and checkout identifiers
- Stores original callback payloads
- Prevents duplicate callback processing
- Uses database transactions and row locks for reconciliation
- Maps cancelled, timed-out, failed, and successful states
- Reconciles amount and phone number before confirmation
- Stores audit events for each transaction
- Runs callback verification through a database queue

## Technology stack

- PHP 8.3+
- Laravel 13
- PostgreSQL
- React 19
- Inertia.js
- Tailwind CSS
- Axios
- SweetAlert2
- Lucide React
- Laravel Fortify authentication
- Safaricom Daraja STK Push API

## Project structure

```text
app/
├── Http/Controllers/MpesaController.php
├── Jobs/VerifyMpesaPayment.php
├── Models/
│   ├── MpesaTransaction.php
│   ├── MpesaCallback.php
│   └── MpesaTransactionLog.php
└── Services/MpesaService.php

database/migrations/
├── *_create_mpesa_transactions_table.php
├── *_create_mpesa_callbacks_table.php
└── *_create_mpesa_transaction_logs_table.php

resources/js/pages/
├── mpesa-pay.jsx
└── payments-transactions.jsx

routes/web.php
config/services.php
storage/certs/cacert.pem
```

## Database tables

### `mpesa_transactions`

Stores the primary payment attempt and final transaction state.

Important fields include:

- `reference`
- `user_id`
- `phone_number`
- `amount`
- `merchant_request_id`
- `checkout_request_id`
- `mpesa_receipt_number`
- `status`
- `result_code`
- `result_description`
- `paid_at`

Statuses:

- `PENDING`
- `PROCESSING`
- `SUCCESSFUL`
- `FAILED`
- `CANCELLED`
- `TIMEOUT`

### `mpesa_callbacks`

Stores Safaricom callback payloads and processing state.

### `mpesa_transaction_logs`

Stores auditable events such as:

- `PAYMENT_CREATED`
- `STK_REQUEST_ACCEPTED`
- `STK_REQUEST_ERROR`
- `CALLBACK_RECEIVED`
- `PAYMENT_CONFIRMED`
- `PAYMENT_FAILED`
- `PAYMENT_RECHECKED`

## Prerequisites

Install the following:

- PHP 8.3 or newer
- Composer
- Node.js 20.19+ or Node.js 22.18+ for Vite Plus
- PostgreSQL
- npm or pnpm
- A Safaricom Daraja developer account
- ngrok or another publicly reachable HTTPS tunnel for local callbacks

## Installation

1. Clone the project:

```bash
git clone <repository-url>
cd mpesa-stk-push
```

2. Install PHP dependencies:

```bash
composer install
```

3. Install frontend dependencies:

```bash
npm install
```

4. Create the environment file:

```bash
cp .env.example .env
```

5. Generate the application key:

```bash
php artisan key:generate
```

6. Configure PostgreSQL in `.env`:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=mpesa_stk_push
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password
```

7. Run migrations:

```bash
php artisan migrate
```

8. Build the frontend:

```bash
npm run build
```

For frontend development:

```bash
npm run dev
```

## M-Pesa environment configuration

Add these values to `.env`:

```dotenv
MPESA_ENV=sandbox
MPESA_CONSUMER_KEY=your_consumer_key
MPESA_CONSUMER_SECRET=your_consumer_secret
MPESA_SHORTCODE=174379
MPESA_PASSKEY=your_sandbox_passkey
MPESA_CALLBACK_URL=https://your-public-domain.example/mpesa/callback
MPESA_CA_BUNDLE=storage/certs/cacert.pem
```

Notes:

- Use `sandbox` for Daraja test credentials.
- Use `production` when switching to the live Safaricom environment.
- `MPESA_SHORTCODE` must match the Daraja application setting.
- The callback URL must be publicly accessible over HTTPS.
- Never commit real credentials or the `.env` file.
- Rotate credentials immediately if they were exposed.

## Queue configuration

The callback verifier uses Laravel jobs.

For local development, set:

```dotenv
QUEUE_CONNECTION=database
```

Start the queue worker:

```bash
php artisan queue:work database --tries=5 --timeout=60
```

For production, use a process supervisor such as Supervisor or Laravel Cloud’s background worker support:

```bash
php artisan queue:work --sleep=3 --tries=5 --timeout=60
```

## Running locally with ngrok

Start Laravel:

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Start ngrok:

```bash
ngrok http 8000
```

Set the HTTPS ngrok URL in `.env`:

```dotenv
APP_URL=https://your-ngrok-domain.ngrok-free.dev
MPESA_CALLBACK_URL=https://your-ngrok-domain.ngrok-free.dev/mpesa/callback
```

Clear cached configuration:

```bash
php artisan optimize:clear
```

Restart the queue worker after changing M-Pesa or callback settings.

When using ngrok’s free browser warning, it can be bypassed by adding the `ngrok-skip-browser-warning` header or replacing the tunnel with a paid/custom domain.

## Application routes

### Public routes

| Method | URL                  | Purpose                  |
| ------ | -------------------- | ------------------------ |
| `POST` | `/mpesa/stk-push`    | Initiate an STK Push     |
| `GET`  | `/mpesa/status/{id}` | Poll transaction status  |
| `POST` | `/mpesa/callback`    | Receive Daraja callbacks |

The callback endpoint must remain public because Safaricom does not send application authentication credentials.

### Authenticated routes

| Method | URL                                            | Purpose                           |
| ------ | ---------------------------------------------- | --------------------------------- |
| `GET`  | `/dashboard`                                   | Application dashboard             |
| `GET`  | `/payments-transactions`                       | Review payment transactions       |
| `POST` | `/payments-transactions/{transaction}/recheck` | Recheck Daraja transaction status |

## Payment lifecycle

1. The customer enters a phone number and amount.
2. Laravel validates the request and creates a `PENDING` transaction.
3. Laravel sends the STK Push request to Daraja.
4. A successful Daraja acceptance changes the transaction to `PROCESSING`.
5. Daraja sends the callback to `/mpesa/callback`.
6. Laravel saves the original callback payload.
7. The verification job queries Daraja using the Checkout Request ID.
8. Callback amount and phone details are matched with the saved transaction.
9. A matching successful payment becomes `SUCCESSFUL`.
10. Cancelled, timed-out, mismatched, or failed payments receive terminal statuses.
11. The React page receives updates through status polling.

## Callback verification rules

A payment is marked successful only when the following checks pass:

- The callback belongs to a known Checkout Request ID
- Daraja reports a successful result
- M-Pesa receipt number is present
- Callback amount matches the stored amount
- Callback phone number matches the stored phone number
- The callback has not already been processed

A callback alone is not sufficient. The verification workflow also queries Daraja before final confirmation.

## Duplicate protection

The module reduces duplicate processing through:

- Unique internal references
- Unique Checkout Request IDs
- Unique M-Pesa receipt numbers
- Callback `processed` flags
- Database row locks during finalization
- Transaction status checks before updates

## Frontend

### Customer checkout

The main checkout is served from:

```text
/resources/js/pages/mpesa-pay.jsx
```

It includes responsive payment controls, amount presets, loading states, polling, and SweetAlert2 dialogs.

### Transactions workspace

The authenticated dashboard is served from:

```text
/resources/js/pages/payments-transactions.jsx
```

It includes server-side search, status filtering, pagination, summary cards, mobile cards, and transaction details.

## Authentication

Laravel Fortify provides login and registration support.

To create a normal application account:

```bash
php artisan tinker
```

Then create or update a user using application models and Laravel hashing conventions.

Do not store plain text passwords in migrations or seeders for deployed environments.

## Testing

Run PHP tests:

```bash
php artisan test
```

Run frontend checks:

```bash
npm run check
```

Run PHP formatting:

```bash
composer lint
```

## Production checklist

Before deploying:

- Set `APP_ENV=production`
- Set `APP_DEBUG=false`
- Generate a secure `APP_KEY`
- Use a valid production PostgreSQL database
- Use Safaricom production credentials
- Set `MPESA_ENV=production`
- Configure a stable HTTPS callback domain
- Store secrets outside source control
- Run migrations during deployment
- Build frontend assets
- Start and supervise queue workers
- Configure application logging and backups
- Add callback request validation or verification controls appropriate to the deployment
- Set an appropriate proxy trust configuration
- Add rate limiting to public payment initiation

## Useful commands

```bash
# Clear Laravel caches
php artisan optimize:clear

# Run migrations
php artisan migrate

# Check routes
php artisan route:list

# Start queue worker
php artisan queue:work database --tries=5

# Build frontend
npm run build

# Start frontend development server
npm run dev

# Run Laravel and frontend development services
composer dev
```

## Security considerations

- Do not expose `.env`, consumer secrets, passkeys, or database credentials.
- Never disable SSL verification in production.
- Keep `storage/certs/cacert.pem` available to PHP/OpenSSL.
- Validate callback payload structure before use.
- Match amounts and phone numbers before marking payments successful.
- Use database locks and unique constraints for reconciliation.
- Restrict transaction administration to authorized users.
- Avoid trusting callback-reported success without verification.

## Custom M-Pesa Integration Support

Need this M-Pesa integration implemented or customized for your application?

**Developer:** Omar Hassan  
**Role:** Software Developer  
**Email:** [hassanomar9218@gmail.com](mailto:hassanomar9218@gmail.com)

Available for Daraja API integrations, Laravel payment modules, PostgreSQL payment reconciliation, React/Inertia dashboards, callback processing, and deployment support.

## License

This project uses the MIT license unless otherwise specified by the repository owner.
