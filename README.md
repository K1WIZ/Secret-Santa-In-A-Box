# 🎄 Secret Santa E-mail Bot (Docker Version)

Welcome to the **Secret Santa E-mail Bot**, the festive automation gremlin that handles all the chaos of drawing names without the need for paper scraps, family arguments, or “who did I get last year again?” debates.

This bot:

- Draws randomized Secret Santa pairings  
- Prevents same-household assignments  
- Now handles Wish Lists!
- Avoids repeating last year’s pairings  
- Sends beautiful Christmas-themed HTML emails  
- Sends the master list privately to the admin  
- Runs automatically every Thanksgiving Day at noon  
- Can also be triggered manually with `-force`
- Now includes usage analytics! (track opens!)  
- Now is packaged to run as a Docker container

In other words:

> **It’s the holiday elf you always wanted — one that doesn’t eat your cookies or unionize.**

---

## 🎁 Features

- 🐳 **Dockerized**: Easy deployment with `docker-compose`.
- 🎅 **Automated Drawing**: Runs automatically on Thanksgiving Day.
- 💰 **Budget Limit**: Easily set a budget limit for the event.
- 💌 **Festive Emails**: Sends individual, Christmas-themed HTML emails.
- ✨ **Wish Lists**: Participants can view their recipient's wishes and set their own.
- 🔔 **Real-time Notifications**: Notifies givers when their recipient updates their wishlist.
- 📅 **Wishlist Reminders**: Admin-configurable reminders every N days until a recipient adds at least one wish.
- 💬 **Anonymous Questions**: Givers can ask their assigned recipient questions and receive replies through their private wishlist portals, with email notifications.
- 👾 **Email Tracking**: Track when participants open their assignment emails.
- 🔒 **Smart Constraints**: Prevents same-family matchups and repeat pairings from last year.
- 🧪 **Admin Dashboard**:
  - Test and commit pairings.
  - **Manual Participant Management**: Add or delete individual participants.
  - **IN/OUT Participation**: Include or exclude participants before a drawing without deleting them. Only IN participants give or receive in manual and automated drawings. Everyone defaults to IN, and the setting is remembered across years until changed.
  - **Resend Emails**: Resend assignment notifications to individual participants.
  - **Wishlist Status**: Track who has (and hasn't) filled out their wishlist.
  - **Security**: Hardened with CSRF protection and robust input validation.
- 🗄 **Persistent Storage**: Uses MySQL for year-over-year tracking.
- 💫 **CSV Import**: Quickly import participants in bulk.

---

## 🛠 Installation & Setup (Docker)

### 1. Clone the project files
```bash
git clone https://github.com/K1WIZ/Secret-Santa-In-A-Box.git
cd Secret-Santa-In-A-Box
```

### 2. Configure Environment Variables
Modify `docker-compose.yml` to set your environment:

```yaml
      APP_BASE_URL: "http://yourdomain.com:8080"
      ADMIN_KEY: "choose_a_strong_password" # Secures your admin pages
      BUDGET_LIMIT: "$50" # Included in all emails
      DB_HOST: "db"
      DB_NAME: "secret_santa"
      DB_USER: "secretsanta"
      DB_PASSWORD: "changeme"
      APP_TZ: "America/New_York"
      SMTP_HOST: "smtp.gmail.com"
      SMTP_PORT: "587"
      SMTP_USER: "yourgmail@gmail.com"
      SMTP_PASS: "your_app_password" # ⚠️ Use a Gmail App Password!
      SMTP_FROM_EMAIL: "santa@example.com"
      SMTP_FROM_NAME: "Secret Santa Bot"
```

### 3. Build and Run
```bash
docker-compose up -d --build
```

### 4. Add Participants
*   **Bulk Import**: Go to `http://yourdomain:8080/import_users.php?key=your_admin_key` to upload a CSV.
*   **Manual Addition**: Use the "Add Single Participant" form on the Admin Dashboard.

### 5. Automation (Cron)
Add a cron job to your host to trigger the drawing:
```bash
0 12 * 11 *  /usr/bin/docker exec -it secretsanta_app php /var/www/html/secret_santa.php
```

---

## 🧪 Admin & Testing

The admin dashboard automatically refreshes every five minutes to update participant
and email-open statistics. Refreshing preserves the current URL (including the admin
key) and uses a GET request so previous form actions are not resubmitted. Unsaved
form entries are cleared by the refresh.

**Upgrading an existing database for IN/OUT participation:** Back up your database,
then apply [001_participant_status.sql](db/migrations/001_participant_status.sql)
once before using the updated application. For the default Compose setup:

```bash
docker compose exec -T db sh -c 'mariadb -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' < db/migrations/001_participant_status.sql
```

New databases receive this column automatically from the initialization script.
Rebuilding containers alone does not update an existing database volume.

**Upgrading for reminders and anonymous questions:** Back up your database and apply
[002_engagement.sql](db/migrations/002_engagement.sql) once before using the updated app:

```bash
docker compose exec -T db sh -c 'mariadb -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' < db/migrations/002_engagement.sql
```

New databases include these tables automatically. Questions and reminder history belong
to an assignment; replacing or deleting that assignment removes its conversations and reminder history.

### Wishlist reminders

**Upgrading for playful reminder messages:** After migration 002, apply
[003_reminder_messages.sql](db/migrations/003_reminder_messages.sql) to existing databases.
New databases include the message tables and 30 seeded messages automatically.
Rebuilding containers alone does not update an existing database volume.
Back up the database before applying migrations.

```bash
docker compose exec -T db sh -c 'mariadb -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' < db/migrations/003_reminder_messages.sql
```

Each successful reminder displays a randomly chosen playful message as a red H2
above the red **Enter My Wishes** button in the festive HTML email. Messages do
not repeat for that assignment until all 30 have been used, and consecutive
reminders never reuse the same message, including across rotation cycles.
Failed sends do not advance the rotation. Replacing an assignment resets its history.
Assignment and resent assignment emails use a green **View Their Wishes** button
and a red **Enter My Wishes** button, both with white text.

Set **Wishlist Reminders → Remind every (days)** on the admin dashboard. The setting
persists across years; `0` (the default) disables delivery. Accepts whole numbers from
1 to 365 days when enabled. A wishlist is complete when it has at least one nonblank
item, matching the dashboard's “Wishlist Filled?” indicator.

Add this **separate daily cron job** on the host (in addition to the drawing job), it will enable reminders limited to the holiday season:

```cron
0 12 * 11,12 * [ "$(date +\%m\%d)" -ge "$((1123 + (5 - $(date -d 'Nov 23' +\%u) + 7) \% 7))" ] && [ "$(date +\%m\%d)" -le 1225 ] && /usr/bin/docker exec secretsanta_app php /var/www/html/wishlist_reminders.php
```

The command only reminds IN recipients with an assignment for the current year in
`APP_TZ`. The first reminder is due N days after assignment creation; subsequent
reminders are due N days after the last successful send. Daily scheduling means
delivery occurs on the first daily run after the interval elapses. Completed
wishlists are skipped automatically; clearing a wishlist makes it eligible again.
Failed sends are logged and retried on the next run. Concurrent runs are guarded by
a database lock. This command never draws names or sends assignment emails.

### Anonymous questions

Open the private wishlist link from an assignment email and use **Anonymous Questions**
to ask your assigned recipient a question (up to 2,000 characters). Recipients see
“From your Secret Santa” and can reply once to each question. Ask another question
to follow up; new questions are limited to one per minute per assignment.

Both participants receive email notifications linking to their own private portal.
Conversation text is stored in the portal, and giver names and private links are
never shared with recipients. Participants should avoid identifying details in
their messages. Conversations are available only for current-year assignments;
database administrators can access stored messages. If notification delivery fails,
the saved message remains available in the portal.

Access the Admin Dashboard at:
`http://yourdomain:8080/admin_secret_santa.php?key=your_admin_key`

**Tools available:**
- **IN/OUT participation**: Mark participants IN or OUT on the dashboard. Only IN participants give or receive in new drawings, including automated drawings. Everyone starts IN. The setting persists across restarts and years until changed; changing it does not modify existing assignments or delete participant history.
- **Generate Pairings**: Test the algorithm or commit final pairings to the DB.
- **Manage Participants**: Add new elves or remove existing ones.
- **Export Participants**: Click "Export Users (CSV)" on the CSV Import page to download all participants with the import-compatible columns `first_name,last_name,email,family_unit`.
- **Resend Notifications**: Use this if someone loses their original assignment email.
- **Wishlist Status**: Monitor progress and see which elves still need to set their wishes.
- **Force Run**: Test the full automation at any time with the `-force` flag:
  ```bash
  docker exec -it secretsanta_app php /var/www/html/secret_santa.php -force
  ```

---

### ☕ Buy Me a Coffee
If this project saved your holiday sanity or prevented at least one family meltdown…

You can buy me a coffee on Venmo:

👉 @wizworks

Cheers, and happy gifting! 🎄😄
