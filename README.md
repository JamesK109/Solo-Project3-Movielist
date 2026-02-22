## Deployment

### Domain & Hosting
- Live URL: https://filmstashclub.site
- Domain Registrar: Bluehost
- Hosting Provider: Bluehost (shared hosting)
- HTTPS: Enabled via hosting provider SSL

### Technology Stack
- Frontend: HTML, CSS, Vanilla JavaScript
- Backend: PHP
- Database: MySQL

### Database
- Type: MySQL
- Hosting: Bluehost MySQL service
- Management Tool: phpMyAdmin

### Deployment and Updates
- Frontend files (index.html, app.js, style.css) are deployed to public_html/
- Backend API files are deployed to public_html/api/
- Database schema and seed data are imported using phpMyAdmin
- To update the application:
  1. Upload modified files to the server using cPanel
  2. api.php belongs in api folder
  3. All frontend files can stay in public.html root
  4. Clear the Bluehost cache if enabled
  5. Hard refresh the browser (Ctrl + Shift + R)

### Configuration and Secrets
- Database credentials are not stored in the repository
- Secrets are managed using environment variables
- Environment variables are configured via Apache .htaccess on the server
- The PHP backend accesses configuration values using getenv() / $_ENV
