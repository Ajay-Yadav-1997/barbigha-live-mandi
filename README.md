<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Running Bihar Local Live Mandi locally

Open PowerShell in the project directory and run:

```powershell
Set-Location 'C:\xampp\htdocs\barbigha-backend'
php artisan migrate
php artisan serve
```

Configure the database connection in `.env` before migrating. Open `http://127.0.0.1:8000` for the website. Mandi rates are also available as JSON at `http://127.0.0.1:8000/api/rates/bihar`.

## Using the marketplace

1. Create a farmer, buyer, or delivery driver account at `/register`.
2. Sign in at `/login` using the registered phone number or email.
3. Farmers can publish crops and manage incoming offers from `/dashboard`.
4. Farmers must upload a clear crop photo when publishing a listing. Buyers can see that photo on the marketplace and listing details before sending an offer.
5. Buyers can browse available crops at `/market`, send an offer on a listing, and follow its status from their dashboard.
6. Farmers and buyers can accept, decline, or counter the current offer when it is their turn to respond. Buyers can revise an offer while it is waiting for the farmer. Every proposal is kept in an immutable revision history, and accepting a counter-offer records the exact accepted revision on the deal. Offers expire three days after the latest proposal; expired offers cannot be accepted, declined, or countered, and the buyer can submit a new revision. The offer page shows the response deadline. Laravel's scheduler expires offers automatically; a stale offer is also expired when a participant next tries to act on it. Accepting creates a confirmed transaction with a public Deal ID. The deal page keeps an event history of acceptance and delivery progress. The farmer or buyer may cancel before delivery approval; after approval, only an administrator may cancel before delivery is confirmed. Buyer delivery confirmation completes the deal; completed deals require a separate dispute/refund process instead of cancellation.
7. Admins can configure effective-dated commission rules and review generated/pending commission reports at `/admin/commissions`. Commission is snapshotted when a deal is accepted. A commission payer can request a fixed-amount UPI payment from their dashboard, submit the UTR and proof, and see its verification history. An administrator must confirm the actual business-account credit under `/admin/payments` before the commission is marked paid; an uploaded screenshot alone never verifies payment. Paid subscription plans use the same manual UPI verification; the user's access stays pending until an administrator confirms the actual credit. A deal summary PDF is created when a deal is accepted. Commission, subscription and payment receipt PDFs are created only after payment verification. A cancelled deal with a collected commission opens an admin refund review; refund receipts are issued only after an administrator confirms the actual outbound bank debit.

Farmers and buyers can manage plans at `/subscriptions`. Free plans preserve the existing unlimited listing/offer behavior until an administrator sets caps. Paid plans are seeded inactive and must be configured with a positive price, duration, features and optional limits under `/admin/subscriptions` before activation. Farmer limits count open listings; buyer limits count pending offer threads. The plan name, price, duration and limits are snapshotted when purchased. A verified plan change during a paid period is queued to start after the current period; there is no proration or automatic refund. The page shows an on-screen expiry reminder within seven days; outbound email/SMS reminders are not implemented.

Authenticated API clients can create offers with `POST /api/offers` and use `POST /api/offers/{offer}/counter`, `/accept`, or `/reject` to respond to the current revision. Only the designated recipient can respond; all prices are rechecked against the listing's mandi minimum on the server. Deals can be cancelled with `POST /api/transactions/{transaction}/cancel` and a required `cancellation_reason`. Participant cancellation rules match the web workflow; admin cancellation is available from the admin transactions page.

## Admin panel

Sign in with an account whose role is `admin`, then open `/admin`. The panel provides marketplace totals, user search and reversible account suspension/reactivation, driver approvals and assignment counts, listing visibility moderation, offer and transaction monitoring, commission rules, manual UPI payment verification, and an audit log of admin changes. Suspending an account blocks web and authenticated API access; admin accounts cannot be suspended from the panel.

Hidden listings are removed from web/API browsing and cannot receive or accept offers. Admins can restore them later. Offers, crop transactions, and delivery records are view-only. Direct-to-driver delivery payment references remain records only; platform commission payments have a separate admin verification workflow. There is no public admin registration or role editor. Set up the first administrator from a trusted existing account through the database.

Commission rules support percentage or fixed amounts, farmer or buyer payer selection, and either the crop amount or the recorded net deal amount as the calculation base. The crop-amount base excludes transport and loading charges. Each accepted deal stores the applied rule, rate, base, payer, and amount; later rule changes do not recalculate existing records. If no active rule is effective when a deal is accepted, no commission is created. A pending commission is automatically waived when its deal is cancelled. A commission already marked paid is not falsely marked refunded; it is flagged for refund review until an actual refund is verified.

To enable commission payments, an administrator configures a business-owned UPI ID and optional QR code at `/admin/payments/settings`. Check the UPI account ownership outside the app before saving it. The payer sees a unique payment reference and server-calculated amount, then submits a UTR and image proof. Proof files are stored privately and only administrators can download them. Admin review records a separate verification history; the admin must check the actual bank/UPI credit before confirming payment. If a previously cancelled deal has an in-flight payment that is later confirmed as credited, it is recorded as collected and flagged for refund review.

### Deal and payment PDFs

The app stores immutable document snapshots and line items. Farmer and buyer accounts can view and download the deal summary from the deal delivery page. It shows the agreed crop, quantity, unit rate, recorded charges/deductions, final agreed amount and participant details. Crop-sale payment terms are not stored, so the document says that the parties agree them directly. The deal summary is a sale record, not a GST Tax Invoice. Once an admin verifies a platform commission payment or subscription payment against actual account credit, separate commission/subscription and payment receipt PDFs become viewable and downloadable from that user's payment page. Document numbers and source keys are unique; another account cannot download a user's payment receipt. Refund receipts are generated for verified commission refunds only.

### Commission refund review

When a deal is cancelled after its platform commission was collected, the app opens one refund-review case for that commission. If a commission payment is verified after the deal was already cancelled, the case is opened at verification time. An admin can record one or more partial refunds, up to the collected commission total, or close the review without recording another refund. Each refund requires a unique bank/UPI reference and an explicit confirmation that the actual outbound debit was checked in the business account. Partial refunds leave the commission marked collected until the full amount is returned; only then does the commission status become `refunded`. A refund receipt PDF records each verified refund and is available to the commission payer. The platform does not refund farmer-buyer crop-sale money or subscription payments in this module.

To test locally, cancel a deal after its commission has been verified, then open `/admin/refunds`. Enter the amount that was actually sent back, the bank/UPI debit reference, and confirm the debit checkbox. The commission payer can check the review and download receipts from the commission payment page. Run `php artisan test tests/Feature/RefundTest.php` for the refund workflow tests.

### Revenue reports

Administrators can open `/admin/reports/revenue` and choose a date range with daily, weekly, monthly, or yearly grouping. Commission generated is grouped by its calculation date; verified commission/subscription collections use the admin bank-credit verification date; refunds use the recorded bank-debit date. Pending commission is grouped by calculation date, while pending payment proofs are grouped by submission date and include only submissions still awaiting review. Net platform collections equal verified commissions less recorded refunds, plus verified subscription revenue. Crop-sale proceeds and driver payments are excluded because the platform does not collect them. Run `php artisan test tests/Feature/AdminRevenueReportTest.php` to test the report.

### UPI commission module ko manually test karein

1. Admin account se `/admin/payments/settings` kholkar apna verified business UPI ID aur optional QR image save karein.
2. Farmer/buyer account se dashboard par pending commission ke `View UPI payment` button ko kholen. App amount aur unique payment reference khud banata hai; browser se amount badla nahi ja sakta.
3. Sirf platform commission UPI se bhejein—farmer-buyer crop sale amount nahi. UTR aur payment proof upload karne ke baad status `Pending verification` rahega.
4. Admin `/admin/payments` par UTR ko actual bank/UPI account credit se milaye. Credit milne par confirmation checkbox tick karke verify karein; screenshot bhar se commission `Paid` nahi hota. Galat/missing credit ko reason ke saath reject karein.
5. Local regression test chalane ke liye `php artisan test --filter=ManualPaymentTest` run karein. Payment request, submitted transaction aur admin verification history alag database tables mein store hote hain.

## Local delivery

After an offer is accepted, the buyer selects a driver from their own roster at `/driver-roster`. A driver must register an account and be approved by an administrator before the buyer can add the driver's registered phone number. The buyer enters route distance, rate per kilometre, handling/loading, and tolls; the app totals the quote and asks the farmer to approve it before pickup. Assigned drivers can sign in and share live GPS for the delivery. The buyer pays the full approved delivery fee directly to the driver; delivery is not split by default or deducted from the farmer's crop proceeds. The farmer records pickup, and the buyer uploads delivery proof before recording a cash or UPI payment. This is a manual payment record only; the app does not collect or transfer money.

## Live delivery tracking

For an approved and assigned driver on an agreed or picked-up delivery, the delivery page shows a live map to the farmer, buyer, and driver. The driver must explicitly consent and allow browser location access; keep the page open while sharing because a browser tab cannot guarantee background tracking. The map refreshes from saved GPS points, shows the last update time, and provides a Google Maps navigation link. OpenStreetMap provides map tiles and may receive the viewed map area; Google Maps opens separately for navigation.

To test locally, create an active delivery assigned to an approved driver. Sign in as that driver in one browser/device, open the delivery page, accept the location prompt, and start sharing. Open the same delivery as its farmer or buyer in another browser/device to view updates. Use `http://localhost` or `http://127.0.0.1` for browser geolocation during local development.

## Driver tracking API for a future mobile app

Drivers register at `/register` with their vehicle details. A logged-in administrator must check the driver's identity and vehicle documents offline, then approve them at `/admin/delivery-partners`. A buyer can add an approved driver's registered phone number to `/driver-roster` and assign only drivers in that roster. The farmer must approve a delivery quote before tracking can start.

Mobile API authentication:

- `POST /api/mobile/delivery/login` for approved drivers.
- `POST /api/mobile/login` for farmers, buyers, and approved drivers.
- Tokens expire after 30 days; send the token as `Authorization: Bearer <token>` on protected requests and sign in again after expiry.
- `POST /api/mobile/delivery/logout` revokes the current token.

Driver app endpoints:

- `GET /api/deliveries/assigned` lists that driver's active deliveries.
- `POST /api/deliveries/{transaction}/tracking/start` starts sharing and records the first point. Send `consent: true`, `latitude`, `longitude`, and optional `accuracy_m`.
- `POST /api/deliveries/{transaction}/tracking/location` records later points; send `latitude`, `longitude`, and optional `accuracy_m` (limited to 12 updates per minute).
- `POST /api/deliveries/{transaction}/tracking/stop` stops sharing.

The farmer, buyer, and assigned driver can read the route history from `GET /api/deliveries/{transaction}/tracking`; other accounts are denied. Sharing is limited to an assigned, active delivery, requires driver consent to start, and stops when the buyer confirms delivery. Location history is scheduled for deletion after 30 days; due offers and expired subscriptions are also processed by Laravel's scheduler. Configure it to run regularly (for local Windows development, run `php artisan schedule:work`; on hosted environments, configure the provider's cron to run `php artisan schedule:run` every minute).

The browser tracking page sends GPS points to the same tracking API. A future native mobile app must request OS location permission, clearly explain sharing, and only send authenticated GPS updates while the driver has opted in for an active delivery. Neither the API nor the browser page guarantees tracking after a device loses network coverage or suspends the page. Use HTTPS in deployment and protect bearer tokens as credentials.

## Deploying to Vercel

This repository is configured to run Laravel in Vercel's container runtime using FrankenPHP. Import the GitHub repository into Vercel with the repository root as the project root. Vercel will build the root `Dockerfile` and deploy new commits automatically.

Before deploying, prepare:

- A managed MySQL database. Do not use the checked-in SQLite database for production; Vercel instances do not provide durable local storage.
- An S3-compatible object storage bucket for crop photos and delivery proof uploads. The Laravel S3 adapter is included. Vercel's local container filesystem is not durable, so do not use the `public` filesystem disk for production uploads. Uploaded files are linked directly, so the bucket or its CDN must provide public object URLs.
- A separate private S3-compatible bucket for payment-proof uploads. Keep it private; do not serve proofs from the public crop-photo bucket.

In the Vercel project's **Settings → Environment Variables**, set the following for Production (and Preview if needed):

```text
APP_KEY                 # Generate once with: php artisan key:generate --show
APP_URL                 # Your deployed HTTPS URL
DB_CONNECTION=mysql
DB_HOST
DB_PORT=3306
DB_DATABASE
DB_USERNAME
DB_PASSWORD
SESSION_DRIVER=database
CACHE_STORE=database
FILESYSTEM_UPLOAD_DISK=s3
FILESYSTEM_PRIVATE_UPLOAD_DISK=private_uploads_s3
AWS_ACCESS_KEY_ID
AWS_SECRET_ACCESS_KEY
AWS_DEFAULT_REGION
AWS_BUCKET
AWS_PRIVATE_BUCKET
```

Set `APP_ENV=production` and `APP_DEBUG=false` as well. If your object-storage provider requires it, also set `AWS_ENDPOINT`, `AWS_URL`, `AWS_PRIVATE_URL`, and `AWS_USE_PATH_STYLE_ENDPOINT`. Add `DATA_GOV_IN_API_KEY` if you want the official mandi-rate integration. Keep all credentials in Vercel or an uncommitted local `.env`; never commit them to GitHub. `QUEUE_CONNECTION=sync` is configured because Vercel does not run a persistent Laravel queue worker.

Before serving real traffic, run database migrations once against the managed production database from a trusted machine or release pipeline configured with the same production `DB_*` values:

```powershell
php artisan migrate --force
```

Do not run migrations at container startup. After adding environment variables, deploy or redeploy the project. Verify the home page and `/up`; test registration/login, public photo uploads, and private payment-proof review after confirming the database and both S3-compatible buckets are reachable. Vercel deployments do not run persistent queue workers or Laravel's scheduler; configure separate managed workers/scheduled invocations if you enable background jobs or scheduled tasks.

## Mandi reference and minimum bid

The home page shows Bihar mandi minimum, modal, and maximum prices from the rates API. Farmers can enter their own expected price or explicitly use the crop-and-district modal price as an editable suggestion. Buyers set their own offers; offers must meet the listing's recorded minimum bid. The mandi reference is guidance, not an automatically imposed sale price.

`GET /api/rates/bihar?commodity=Wheat&district=Sheikhpura&limit=50` returns market rows, and `GET /api/rates/bihar/reference?commodity=Wheat&district=Sheikhpura` returns a modal reference and minimum-bid suggestion. Rates are cached for 30 minutes. The backend prefers the official data.gov.in Agmarknet API; configure `DATA_GOV_IN_API_KEY` in `.env` (and Vercel environment variables for production) to enable it. If the key is absent or the official API has no matching data, the backend uses its fallback provider when available and returns the provider's source/attribution. When neither source provides data, it does not invent a price.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
