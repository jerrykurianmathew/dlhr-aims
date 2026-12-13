## Rules
- **Database Migrations:** Because the deployment pipeline (Hostinger via FTP) does not automatically run database migrations, ALWAYS explicitly notify the user whenever a database migration is created or updated. Inform them that they need to manually run php artisan migrate on their server or via phpMyAdmin for the changes to take effect in production.
