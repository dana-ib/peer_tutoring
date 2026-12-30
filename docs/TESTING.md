# Testing

## Flutter

Run:

```powershell
flutter pub get
flutter analyze
flutter test
flutter run -d <android-device-id>
```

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
