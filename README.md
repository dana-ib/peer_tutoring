# Peer Study & Tutoring Slot Reservation System

A Flutter, PHP, and MySQL application for university peer-tutoring reservations.

## Features

- Student, tutor, and protected administrator interfaces
- Database-backed Student, Tutor, and Admin role memberships with dashboard switching
- Cloudflare Turnstile login/registration verification
- SMTP email verification workflow
- 24-hour bearer sessions
- Tutor subject profiles and availability slots
- Student and tutor overlap prevention
- Room conflict and room capacity validation
- Transactional, row-locked final-place reservation handling
- Reservation history, cancellation, reminders, and admin analytics

## Project layout

- `lib/`: Flutter models, providers, services, screens, and widgets
- `backend/`: PHP PDO API, middleware, authentication, and scheduling endpoints
- `database/database.sql`: normalized MySQL schema and seed subjects/rooms
- `docs/TESTING.md`: test instructions

## Local prerequisites

- Flutter stable and Dart
- An Android emulator or physical device
- Online PHP hosting and MySQL for deployed features

PHP and MySQL are not used locally by the default Flutter build. The repository
does not contain database credentials or API secrets.

## Online MySQL setup

1. Create an empty MySQL database through the hosting control panel.
2. Create a least-privilege database user.
3. Import `database/database.sql` with phpMyAdmin or the host SQL console.
4. Use the database name in the PHP environment configuration.

### Deploying multiple roles to an existing database

The multi-role backend requires the additive migration
`database/migrations/20261230_add_user_roles.sql`. For an existing installation:

1. Make and verify a database backup.
2. Upload the migration file and inspect the target database name.
3. Run the migration manually in phpMyAdmin or the host's MySQL console. It
   creates `user_roles`, assigns Student to every existing account, and copies
   legacy Tutor/Admin assignments. It does not drop, recreate, or delete tables
   or user data, and is safe to rerun.
4. Confirm each existing user has a Student row and that legacy tutors/admins
   have their additional row.
5. Deploy the PHP backend, then deploy the Flutter client. Do not deploy the
   multi-role backend before applying the migration.

The legacy `users.role` column remains for compatibility and is not an
authorization source. New permissions must be assigned through protected
backend operations; users cannot assign roles from Flutter.

## PHP hosting setup

1. Upload the contents of `backend/` to a public path such as `https://domain.example/api`.
2. Copy `backend/.env.example` to `backend/.env`.
3. Set database, Cloudflare Turnstile, SMTP, and application URL values.
4. Never commit `.env`.
5. Add an HTTPS cron job for `utils/process_reminders.php` every minute.

## API CORS

The API permits Flutter Web development origins on `http://localhost` with an
optional valid port. If Flutter Web is deployed on a different origin, set
`CORS_ALLOWED_ORIGINS` in the backend environment to a comma-separated list of
exact origins, such as `https://tutoring.example.edu` (no paths or trailing
slashes). The API does not allow credentialed wildcard origins.

### Initial administrator provisioning

1. Register a normal account, verify its email, and confirm the account is active.
2. On the PHP host, run the CLI-only script once with that account's email:

   ```sh
   php backend/scripts/provision_admin.php admin@example.edu
   ```

3. The script refuses web requests, requires a verified active student, serializes
   provisioning with a MySQL advisory lock, and refuses to run after an admin exists.
   Run it from a host shell with access to `backend/.env`; never expose it as a web endpoint.

The reminder processor sends reminder email through configured SMTP. The Flutter
app also schedules a local Android reminder after receiving reservation data from
the API.

## CAPTCHA

Create a Cloudflare Turnstile site:

1. Create a widget and add the deployed app's domain.
2. Put the Turnstile public site key in:
   `--dart-define=TURNSTILE_SITE_KEY=your-site-key`
3. Put the secret key in `backend/.env` as `TURNSTILE_SECRET_KEY`.
4. On mobile, set `--dart-define=TURNSTILE_BASE_URL=https://your-allowed-hostname.example`
   to a hostname configured for the Turnstile widget. Web uses its actual page hostname.
5. Registration and login reject missing or failed Turnstile verification.

## Email verification

For Gmail SMTP, set `SMTP_HOST=smtp.gmail.com`, `SMTP_PORT=587`,
`SMTP_USERNAME` to the Gmail account, and `SMTP_PASSWORD` to that account's
Google App Password (2-Step Verification must be enabled). Set
`SMTP_FROM_EMAIL` to the same Gmail address or a configured Gmail alias, and set
`SMTP_FROM_NAME` to the display name. Keep the App Password only in EthioDeploy
environment settings or the untracked `backend/.env`.

Set `APP_URL` to the public HTTPS base URL where the PHP API's `auth/` directory
is deployed, without a trailing path to the verification script. Registration
builds the link as `${APP_URL}/auth/verify.php?token=...`; delivery fails if the
URL is missing or is not a valid HTTPS URL.

Registration creates a random 32-byte verification token hashed in MySQL. The
token link expires after 24 hours.

## Flutter API configuration

Pass the deployed API URL at run/build time:

```powershell
flutter run -d <device-id> --dart-define=API_BASE_URL=https://domain.example/api --dart-define=TURNSTILE_SITE_KEY=your-site-key
```

For a release build:

```powershell
flutter build apk --release --dart-define=API_BASE_URL=https://domain.example/api --dart-define=TURNSTILE_SITE_KEY=your-site-key
```

Do not use `localhost` for a physical phone. The API URL must be HTTPS and
reachable from the phone.

## Android physical-device deployment

1. Enable Developer Options and USB debugging on the phone.
2. Connect it and approve the computer.
3. Run `flutter devices`.
4. Run the command above with the returned device ID.
5. Grant notification permission on first reservation.
6. Android battery optimization or manufacturer app restrictions may prevent
   exact background notifications.

## API endpoints

- `POST auth/register.php`
- `POST auth/login.php`
- `GET auth/verify.php?token=...`
- `POST auth/logout.php`
- `GET slots/subjects.php`
- `GET slots/rooms.php`
- `GET slots/search.php`
- `GET slots/search.php?time=HH:MM` (shows sessions starting at or after the preferred time)
- `POST slots/create.php`
- `PUT/PATCH slots/update.php`
- `DELETE slots/delete.php?id=...`
- `POST reservations/create.php`
- `POST reservations/cancel.php?id=...`
- `GET reservations/student_history.php`
- `GET tutors/profile.php`, `POST tutors/profile.php`
- `GET tutors/slots.php`
- `GET tutors/bookings.php`
- `GET students/profile.php`
- `GET admin/users.php`
- `GET admin/reservations.php`
- `POST admin/tutor_permissions.php`
- `POST admin/complete_reservation.php`
- `GET admin/analytics.php`

## Testing

See [docs/TESTING.md](docs/TESTING.md). The PHP integration suite requires a
disposable MySQL database, a running API using that database, and PHP cURL.

## External configuration remaining

Online deployment, Cloudflare keys, SMTP credentials, MySQL credentials, and
the push/email reminder delivery provider require credentials owned by the user.
