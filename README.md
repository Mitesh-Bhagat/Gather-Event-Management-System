# Gather — Event Management System

Gather is a PHP and MySQL web application for campus and alumni events. Visitors can discover events, propose a workshop or seminar, and save a QR pass. An administrator reviews proposals, publishes events, manages registration and checks guests in.

**Author** — Mitesh Bhagat  
**Environment** — Local XAMPP installation · Asia/Kolkata · INR

> **Demo scope**  
> This edition accepts connections from localhost only. The ₹100 checkout simulates a transaction. Funding requests record decisions. Neither feature moves money or requires a payment gateway.

[Local setup](#local-setup) · [Faculty demo](#faculty-demo) · [Database](#database) · [Troubleshooting](#troubleshooting)

## Features by role

| Role | Available actions |
| --- | --- |
| Visitor | Browse upcoming and past events, search by keyword, filter by category and open full details. |
| Organiser | Submit a proposal, ask for financial support, track its status privately and respond to an admin payment request. |
| Attendee | Register for an available event, try the simulated checkout and save a QR pass as an image or printable PDF. |
| Administrator | View counts and recent requests, publish events, search and review proposals, manage funding, configure seats and verify passes. |

Visitors and organisers can use the public pages without creating an account. The home page shows up to three upcoming events. The full listing also includes past events.

## Local setup

### Requirements

- Apache, PHP 8+ with PDO MySQL, Argon2id and working sessions, and MySQL or MariaDB. XAMPP can provide these on Windows.
- A local database account with permission to create the database and tables.
- A modern browser with cookies and JavaScript enabled. A camera is optional.

### Run on Windows

1. Copy the project folder into the XAMPP web root. Confirm that the home page is at `C:\xampp\htdocs\EventManagement\index.php`. Avoid a second nested `EventManagement` folder.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Check `config.php`. Match the database host, port, username and password to your local installation. The default host is `127.0.0.1` and the port is `3306`.
4. Open [Gather](http://localhost/EventManagement/). If Apache uses port 8080, open [Gather on port 8080](http://localhost:8080/EventManagement/).
5. Select **Login**. The default username is `Admin123`. Use the password supplied privately with your installation, or your current password if you have changed it.
6. On first sign-in, open **Change password**, choose a unique password of 15–128 characters and sign in again.

The application creates `gather_local` and the core tables on the first visit. Request and ticket tables are initialised when their modules run. No manual SQL import, Composer installation or frontend build is required for normal setup.

### Initial administrator setup

For a fresh installation without a supplied password, generate an Argon2id hash before the first page load. In Windows PowerShell, run the following from the project folder. The password is entered at a hidden prompt.

```powershell
$secret = Read-Host "Choose a unique admin password (15-128 characters)" -AsSecureString
$credential = [System.Net.NetworkCredential]::new("", $secret)
& {
    $OutputEncoding = [System.Text.UTF8Encoding]::new($false)
    $credential.Password | & 'C:\xampp\php\php.exe' -r 'echo password_hash(rtrim(fgets(STDIN)), PASSWORD_ARGON2ID), PHP_EOL;'
}
Remove-Variable secret, credential
```

Use a password without trailing whitespace. Copy the complete hash into the single-quoted `hash` value in `config.php`. Keep local credentials private.

**Existing installations** use the hash in `admin_credentials`. Editing the initial hash in `config.php` does not reset an existing account. Use the password change page while signed in.

## Faculty demo

Use a regular browser window for the administrator and a private window for the visitor. This keeps the two sessions separate.

| Step | Action | Expected result |
| --- | --- | --- |
| 1 | As a visitor, submit **Alumni Career Mentoring Workshop** with a future date, valid contact details, venue and start/end times. Request ₹2,500 for materials. | The request is **Pending**. Save the private tracking code on the confirmation screen. |
| 2 | As admin, open **Event Requests**, filter by Pending and open the workshop. Revise the support amount to ₹2,000 and accept it. | The organiser can see the funding decision through the tracker. The event still needs approval. |
| 3 | Approve the event and search for it in **View events**. | The workshop appears once. Repeating approval cannot publish a second copy of the same request. |
| 4 | Open **Dashboard → Manage passes → Manage & check in** for the workshop. Select **Free**, set capacity to 25, open registration and save. | Visitors can register from the event detail page. |
| 5 | In the visitor window, register with a test email and select **Save QR image**. | A pass is issued. Save it before ending the browser session. |
| 6 | As admin, choose the QR image and check in the guest. Try the same pass again. | The attendance count increases once. The second attempt is flagged. |
| 7 | Submit a separate proposal and reject it. Check its status using its own code. | It appears under Rejected and stays out of the public listing. |

### Try the ₹100 ticket simulator

In **Dashboard → Manage passes**, select **Create two demo events**. This creates a free event and a ₹100 event with 25 seats each. Open the ₹100 event as a visitor, start checkout and simulate failure. Retry and simulate success. Only successful checkout should issue a paid demo pass.

### Track funding and payment requests

| Direction | Workflow |
| --- | --- |
| Organiser → admin | The organiser may request support with a custom INR amount or leave the amount open for discussion. Admin can revise, accept or reject support. |
| Admin → organiser | Admin can request, update or withdraw a custom payment amount. The organiser can agree or decline through the private tracker. |

These decisions are separate from attendee ticket prices. Rejecting the event closes payment proposals.

The private tracking code grants access to the request and payment responses. Save it immediately. Gather sends no email. If the code is lost, the admin can verify the organiser's identity, open the request and use **Generate replacement code**. Share the replacement privately. A request ID alone cannot open the tracker.

## Project map

| Files | Purpose |
| --- | --- |
| `index.php`, `events-listing.php`, `events-listing.js` | Home page, searchable listing, category filters and event details |
| `request-event.php`, `payment-requests.php` | Public proposals, private tracking and payment decisions |
| `login.php`, `logout.php`, `password.php` | Admin authentication and password changes |
| `dashboard.php`, `add.php`, `event-requests.php` | Dashboard, direct publication and proposal review |
| `tickets.php`, `tickets.js` | Registration, checkout simulation, QR passes and attendance |
| `common.php`, `config.php` | Shared layout, sessions, database initialisation and local settings |
| `static/style.css`, `home.css`, `events.css`, `events-listing.css`, `requests.css`, `tickets.css` | Shared theme and page-specific layouts |

The white theme with blue and purple accents can be adjusted in the `:root` variables in `static/style.css`. The home page hero also has separate colours in `home.css`. Use **Ctrl + F5** after stylesheet changes.

## Database

| Table | Stores |
| --- | --- |
| `events` | Published event titles, descriptions, start times and venues |
| `gather_event_info` | Categories, organisers and end times |
| `event_requests` | Proposals, requester details, review status and published event links |
| `gather_request_funds` | Tracking code hashes, support amounts and payment decisions |
| `gather_box_office` | Pass type, capacity and registration settings |
| `gather_registrations` | Attendee records, pass verification data and check-in times |
| `admin_credentials` | Admin password hash and credential revision |
| `failures` | Recent failed authentication attempts |

### Optional faculty dataset

> **Destructive import**  
> The separate `Gather_Faculty_Demo.sql` script replaces events, proposals, funding records, ticket settings, registrations and check-ins. It preserves the admin credentials and login failure records.

If you have this script, first open Gather to initialise the database. Export `gather_local` from [phpMyAdmin](http://localhost/phpmyadmin/) and store the backup outside the web root. Stop other users from submitting changes. Import the script only into a disposable local demo installation. Keep the script and its demo tracking codes out of public repositories.

For a quick ticket demonstration without replacing existing records, use **Create two demo events** instead.

## Access and session behaviour

- Admin pages check the authenticated PHP session. Login regenerates the session ID. Admin sessions expire after 30 minutes of inactivity.
- Passwords use Argon2id. A password change invalidates older admin sessions.
- Forms use CSRF tokens. Database operations use PDO prepared statements for user-supplied values.
- Login and password changes share a limit of five failed attempts in a rolling five-minute window.
- This build checks the local host and client address. Public hosting requires a separate deployment review. Keep XAMPP private.

Before sharing the project, exclude local secrets, real attendee data, SQL backups, QR passes and tracking codes. Provide a sanitised configuration template for other developers.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| Database unavailable | Start MySQL, check the connection details in `config.php` and confirm PDO MySQL and database creation permissions. |
| Form expired | Reload the form, allow cookies and use the same hostname throughout the session. Re-enter the details and submit once. |
| Too many attempts | Wait for failed attempts to leave the five-minute window. Check the current password before retrying. |
| No registration button | Confirm the event is in the future, booking settings are saved, registration is open and seats remain. |
| Camera unavailable | Use **Choose QR image** or enter the pass code manually on the correct event. |
| Localhost-only message | Open the portal on the XAMPP machine using the localhost URL. |

## Third-party credits

`tickets.js` bundles **jsQR 1.4.0** by Cosmo Wolfe and contributors (Apache 2.0) and **qrcode-generator 2.0.4** by Kazuhiko Arase (MIT). Their licence notices are included in the file.
#   G a t h e r - E v e n t - M a n a g e m e n t - S y s t e m  
 