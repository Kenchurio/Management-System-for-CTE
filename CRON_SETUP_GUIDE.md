# NotiFi — Cron Job Setup Guide
**File:** `notification_triggers.php`  
**Runs:** Every day at 8:00 AM  
**Does:**  
- Sends daily deadline countdown SMS + in-app: 7 days → 6 → 5 → 4 → 3 → 2 → 1 → same day  
- Sends overdue requirement alerts (once per day per faculty)  
- Sends overdue task alerts (once per day per faculty)

---

## Option A — cPanel (most common for Philippine web hosts)

This is the easiest method if your hosting is on cPanel (Hostinger, LiteServer, etc.).

1. Log in to **cPanel**
2. Go to **Cron Jobs** (under Advanced)
3. Set the timing fields:

   | Field   | Value | Meaning       |
   |---------|-------|---------------|
   | Minute  | `0`   | at minute 0   |
   | Hour    | `8`   | at 8 AM       |
   | Day     | `*`   | every day     |
   | Month   | `*`   | every month   |
   | Weekday | `*`   | every weekday |

4. In the **Command** field, enter (replace the path with your actual path):

   ```
   /usr/bin/php /home/youraccount/public_html/notification_triggers.php
   ```

   To find your exact PHP path, run this in cPanel Terminal:
   ```bash
   which php
   ```

5. Click **Add New Cron Job**

> **How to find your path:** In cPanel → File Manager, navigate to where your NotiFi files are. The full path shown at the top (e.g. `/home/youraccount/public_html/`) is what you use.

---

## Option B — HTTP-triggered cron (if CLI access is not available)

Some shared hosts don't let you run PHP from CLI. Use an HTTP cron trigger instead.

### Step 1 — Set a secret token in your `.env` file

Open your `.env` file and add:
```
CRON_SECRET=notifi_cron_2025_abc123
```
(Use any long random string — keep it private.)

### Step 2 — Set up the cron to hit the URL

In cPanel Cron Jobs, use `curl` instead of `php`:

```
0 8 * * * curl -s "https://yourdomain.com/notification_triggers.php?secret=notifi_cron_2025_abc123" > /dev/null 2>&1
```

Replace `yourdomain.com` with your actual domain and the secret with what you put in `.env`.

### Alternatively — use a free external cron service

If your host has no cron at all, use a free service like **cron-job.org**:

1. Go to https://cron-job.org and create a free account
2. Create a new cron job:
   - **URL:** `https://yourdomain.com/notification_triggers.php?secret=notifi_cron_2025_abc123`
   - **Schedule:** Daily at 08:00
3. Save it — it will call your URL every day automatically

---

## Option C — Linux VPS (if you manage your own server)

```bash
# Open your crontab
crontab -e

# Add this line (replace path as needed)
0 8 * * * /usr/bin/php /var/www/html/notification_triggers.php >> /var/log/notifi_cron.log 2>&1
```

The `>> /var/log/notifi_cron.log` part saves the output to a log file so you can verify it ran.

---

## Verifying it works

### Manual test (CLI)
```bash
php /path/to/notification_triggers.php
```
You should see output like:
```
2025-06-15 08:00:01 | NotiFi cron complete
  Reminders sent  : 4
  Overdue req     : 1
  Overdue tasks   : 0
  REMINDER  [T124] Syllabus — 3d left
  REMINDER  [TEO124] Syllabus — 3d left
```

### Manual test (HTTP)
Visit in your browser:
```
https://yourdomain.com/notification_triggers.php?secret=YOUR_CRON_SECRET
```

### Check the PHP error log
The script writes a summary to PHP's error log every run. In cPanel, go to **Errors** or check `/home/youraccount/logs/error_log`.

---

## What SMS messages look like

**7 days before deadline:**
```
[ Deadline Reminder ] 7 days left
Syllabus
Due: June 15, 2025 | Please prepare your submission.
-- NotiFi | CTE Department
```

**3 days before:**
```
[ Deadline in 3 Days ]
Syllabus
Due: June 15, 2025 | Please submit as soon as possible.
-- NotiFi | CTE Department
```

**1 day before:**
```
[ Deadline Tomorrow ]
Syllabus
Due: June 15, 2025 | Submit before the deadline.
-- NotiFi | CTE Department
```

**Same day:**
```
[ Deadline Today ]
Syllabus
Due: June 15, 2025 | Please submit immediately.
-- NotiFi | CTE Department
```

**Overdue:**
```
[ Overdue Requirement ]
Syllabus
Was due: June 15, 2025 (2 day(s) ago)
Please submit immediately.
-- NotiFi | CTE Department
```

---

## Important notes

- **Duplicate prevention is built in.** The script checks the database before sending — a faculty member will never get two reminders for the same requirement on the same day, even if the cron runs twice.
- **Approved submissions are skipped.** If a faculty member already submitted and it was approved, they will not receive reminders for that requirement.
- **Program filtering is respected.** Faculty only get reminders for requirements assigned to their program (or all-program requirements).
