# Rivora documentation

Technical notes are written against the checked-in PHP routes, schema and CI workflow. The screenshot gallery is historical and uses synthetic demo records; it does not claim the XAMPP instance is currently healthy.

## Engineering documents

- [Architecture and request lifecycle](ARCHITECTURE.md)
- [Database schema and migrations](DATABASE_SCHEMA.md)
- [Implemented API routes](API_DOCUMENTATION.md)
- [Security controls and limits](SECURITY.md)
- [Local XAMPP setup](LOCAL_SETUP.md)
- [Tests and verified results](TESTING.md)
- [Benchmark method and limits](PERFORMANCE.md)
- [Member and admin flows](USER_FLOWS.md)
- [Backup and recovery](RECOVERY.md)
- [Engineering decisions](DECISIONS.md)

## Historical screenshots

All images below were captured from the local application or phpMyAdmin on 9 December 2026. They are retained as historical evidence while the original XAMPP database is unavailable. No screenshot includes passwords, hashes, session tokens or database credentials. The users-table capture was excluded because it showed an account name.

### Application

- [Homepage](screenshots/homepage-historical.jpg)
- [Discussion feed and pagination](screenshots/discussion-feed-historical.jpg)
- [Search and category filters](screenshots/search-and-filters-historical.jpg)
- [Thread with nested replies](screenshots/discussion-thread-nested-historical.jpg)
- [Create discussion form](screenshots/create-discussion-historical.jpg)
- [Login](screenshots/login-historical.jpg)
- [Registration](screenshots/registration.jpg)
- [Member profile](screenshots/user-profile-historical.jpg)
- [Notifications](screenshots/notifications-historical.jpg)
- [Admin dashboard](screenshots/admin-dashboard-historical.jpg)

### phpMyAdmin

- [Database structure](screenshots/phpmyadmin-schema.jpg)
- [Synthetic discussion rows](screenshots/database-discussions-historical.jpg)
- [Synthetic replies](screenshots/database-replies-historical.jpg)
- [Synthetic vote](screenshots/database-vote-historical.jpg)
- [Synthetic bookmark](screenshots/database-bookmarks-historical.jpg)
- [Synthetic notifications](screenshots/database-notifications-historical.jpg)
- [Synthetic report](screenshots/database-reports-historical.jpg)

Mobile and dark-mode screenshots are not included: no safe historical capture was available, and the current XAMPP database outage prevents a fresh local capture. No mockups or generated images are used.
