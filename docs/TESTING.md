# Testing

## Flutter

Run:

```powershell
flutter pub get
flutter analyze
flutter test
flutter run -d <android-device-id>
```

### Local Turnstile registration

The app's configured production site key remains active on localhost. For a
local API test only, explicitly pass Cloudflare's official test site key at
Flutter run time. The web client still sends the resulting token to the PHP API
for Siteverify; CAPTCHA is not bypassed.

1. Use a disposable local MySQL database and configure the existing ignored
   `backend/.env` to connect to it. Set its `TURNSTILE_SECRET_KEY` to the
   official test secret key provided for local development. Do not change
   EthioDeploy's production secret.
2. From the repository root, serve the PHP API:

   ```powershell
   php -S 127.0.0.1:8000 -t backend
   ```

3. In another terminal, run Flutter Web on a localhost origin and point it at
   the local API:

   ```powershell
   flutter run -d chrome --web-hostname localhost --web-port 7357 --dart-define=API_BASE_URL=http://127.0.0.1:8000 --dart-define=TURNSTILE_SITE_KEY=YOUR_LOCAL_TEST_SITE_KEY
   ```

4. Complete registration with a new test email. The success criteria for this
   test are an HTTP 201 registration response and no `CAPTCHA verification
   failed` error. This confirms the server accepted the token via Siteverify.
   Local SMTP delivery is separate and may report `email_sent: false`.
5. Stop the local PHP and Flutter processes when finished. Keep the test secret
   only in the ignored local `backend/.env`; never copy it to EthioDeploy. Do
   not set the test site key when the app calls the deployed production API.

## PHP integration tests

Run only against a disposable database whose name contains `test`. The API must
be running against the same database, and the PHP cURL extension must be enabled.
The suite creates uniquely named fixture accounts/rooms and removes those
fixtures after it completes. Set `RUN_CSCI410_INTEGRATION_TESTS=1` explicitly:

```powershell
$env:RUN_CSCI410_INTEGRATION_TESTS="1"
$env:TEST_API_BASE_URL="https://your-test-domain/api"
php backend/tests/integration.php
```

Provision a disposable database named, for example, `peer_tutoring_test`.
Because `database/database.sql` selects the default `peer_tutoring` database,
import a test-only copy with its `USE peer_tutoring;` line changed to
`USE peer_tutoring_test;`. Configure the backend `.env` to use the test database
and serve the API before invoking the suite. Never run these destructive fixture
tests against production.

The suite checks bearer authentication, role authorization, tutor overlap
prevention, room overlap prevention, room capacity, student overlap prevention
(including parallel overlapping reservation attempts), reservation creation,
cancellation, and administrator-only completion.

For multi-role coverage, first apply
`database/migrations/20261230_add_user_roles.sql` to the disposable test
database. The integration suite then checks Student-only, Student+Tutor, and
Student+Admin profile role arrays, protected admin access, and that tutor
approval adds Tutor without removing Student.
