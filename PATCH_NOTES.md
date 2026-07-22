# CTE System — High-Severity Patches

## save_ipcr_rating.php
Added CSRF token check after the role gate. Was the only mutation endpoint missing it.
Rejects with `{"success":false,"error":"Invalid token"}` on mismatch.

## edit_requirement.php · save_manual_rating.php · add_requirement_to_library.php · set_active_semester.php
Replaced `'Database error: ' . $conn->error` with a generic user message.
Real error is now logged via `error_log()` server-side only.

## semester_dates_settings.php
Replaced `die('Invalid CSRF')` blank-page with a session error message + redirect back to the same page.

## ipcr_rate.php
Same `die('Invalid CSRF')` fix. Redirects back to `ipcr_rate.php?id=...` preserving the faculty ID in the URL.

## back_faculty_details.php (bonus — same pattern found during verification)
`$conn->error` was echoed into the HTML success/error banner. Fixed to log + generic message.
