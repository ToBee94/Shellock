# Shellock

A comprehensive SSH key management solution with multi-tenant architecture that enables organizations to centrally manage SSH access to their servers.

## 🚀 Features

### Backend (Symfony 7.3 + PHP 8.4)
- **Multi-Unit System**: Complete isolation between different organizations
- **Permission-based Access Control**: Granular permissions (manage_users, manage_servers, manage_ssh_keys, view_audit_logs, export_audit_logs)
- **Server Management**: Central management of SSH servers with registration codes
- **SSH Key Management**: Secure storage and management of SSH keys
- **AuthorizedKeysCommand Integration**: Seamless integration into SSH servers
- **Comprehensive Audit Logging**: Full activity tracking with export capabilities
- **RESTful API**: Complete REST API for all functions

### Frontend (Twig Templates + TailwindCSS)
- **Server-side Rendered**: Responsive design with TailwindCSS
- **Dashboard**: Overview of servers, users, SSH keys and recent activity
- **Server Management**: Interface for server registration and configuration
- **SSH Key Management**: User-friendly key management
- **User Administration**: Admin interface for user management
- **Audit Log Viewer**: Comprehensive audit log interface with statistics

### Infrastructure
- **Symfony Framework**: Modern PHP framework with Doctrine ORM
- **MySQL/MariaDB**: Robust data persistence
- **Automated Server Registration**: Bash script for easy server integration
- **Namespace**: Shellock\\ (previously App\\)

## 📋 Prerequisites

- **PHP 8.4** or higher
- **Composer**
- **MySQL/MariaDB**
- **Node.js & npm** (for frontend assets)
- **Git**
- For server registration: **curl**, **jq**, **systemd**

## 🛠️ Installation & Setup

### 1. Clone Repository

```bash
git clone <repository-url>
cd ssh-server
```

### 2. Install Dependencies

```bash
# Install PHP dependencies
composer install

# Install Node.js dependencies
npm install
```

### 3. Configure Environment

```bash
cp .env .env.local
# Edit .env.local with your database credentials
```

### 4. Setup Database

```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
```

### 5. Build Assets & Start

```bash
# Build assets
npm run build

# Start development server
symfony server:start
# or
php -S localhost:8000 -t public/
```

The application will be available at:
- **Application**: http://localhost:8000

### 6. First Steps

1. **Register First User**: Open http://localhost:8000/register and create the first admin account
2. **Configure Unit**: The first registered user automatically becomes admin of the new unit
3. **Add Servers**: Create servers in the web interface and receive registration codes

## 🖥️ Server Registration

### Automatic Registration

Run the provided script on the target server:

```bash
# Download script directly with registration code
curl -sSL "https://your-domain.com/api/server-setup/script/<REGISTRATION_CODE>" -o register-server.sh
chmod +x register-server.sh

# Run the script
sudo ./register-server.sh
```

**Example:**
```bash
curl -sSL "https://shellock.example.com/api/server-setup/script/abc123-def456-ghi789" -o register-server.sh
chmod +x register-server.sh
sudo ./register-server.sh
```

**Or even simpler with one-liner:**
```bash
curl -sSL "https://shellock.example.com/api/server-setup/script/abc123-def456-ghi789" | sudo bash
```

### What happens during registration?

1. **Server Registration**: Connection to backend and confirmation of registration
2. **SSH Configuration**: Automatic configuration of SSH daemon settings
3. **AuthorizedKeysCommand Setup**: Installation of key retrieval script
4. **Health Monitoring**: Setup of systemd service for health checks
5. **Service Restart**: Restart of SSH daemon with new configuration

## 👥 User Management

### Roles and Permissions

**Available Permissions:**
- `manage_users`: Create, edit, delete users
- `manage_servers`: Add and configure servers
- `manage_ssh_keys`: Manage SSH keys
- `view_audit_logs`: View audit logs and activity
- `export_audit_logs`: Export audit logs for compliance

**Permission Assignment:**
Permissions are assigned individually to users and checked throughout the application interface and API endpoints.

### Access Concept

1. **Unit Isolation**: Users can only access servers from their own unit
2. **Server-User Mapping**: Each server has defined system users (e.g. root, deploy)
3. **Individual Access**: Admins can grant users access individually or in groups
4. **SSH Key Activation**: Keys can be temporarily disabled

## 🔧 Development

### Development

```bash
# Install dependencies
composer install

# Database migrations
php bin/console doctrine:migrations:migrate

# Run tests
php bin/phpunit

# Code coverage
php bin/phpunit --coverage-html coverage

# Start development server
symfony server:start
```

### Frontend Assets

```bash
# Install dependencies
npm install

# Watch and build assets
npm run watch

# Build for production
npm run build
```

### API Documentation

The REST API provides the following main endpoints:

#### Server Management
- `GET /api/servers` - List all servers of the unit
- `POST /api/servers` - Create new server
- `GET /api/servers/{id}` - Get server details
- `POST /api/servers/{id}/users` - Add server user
- `POST /api/servers/register/{code}` - Register server

#### SSH Keys
- `GET /api/user/ssh-keys` - List own SSH keys
- `POST /api/user/ssh-keys` - Add new SSH key
- `DELETE /api/user/ssh-keys/{id}` - Delete SSH key
- `GET /api/ssh-keys/{serverId}/{username}` - Retrieve keys for server (AuthorizedKeysCommand)

#### User Management
- `GET /api/users` - List users in unit
- `POST /api/users` - Create new user
- `PUT /api/users/{id}` - Update user
- `DELETE /api/users/{id}` - Delete user

#### Audit Logs
- `GET /api/audit-logs` - List audit logs with filtering
- `GET /api/audit-logs/statistics` - Get audit log statistics
- `GET /api/audit-logs/export` - Export audit logs

## 🧪 Testing

### Running Tests

```bash
# All tests
php bin/phpunit

# Unit tests only
php bin/phpunit tests/Unit

# Integration tests only
php bin/phpunit tests/Integration

# With coverage
php bin/phpunit --coverage-html coverage
```

### Test Categories

**Unit Tests:**
- Entity tests (User, Server, SshKey, AuditLog, etc.)
- Service tests (UserManagementService, ServerManagementService, etc.)
- DTO tests (Data Transfer Objects)

**Integration Tests:**
- API integration tests
- SSH key workflow tests
- Database integration tests

**Functional Tests:**
- Controller tests
- End-to-end functionality tests
- Authentication flow tests

## 🔒 Security Concept

### Multi-Tenant Security
- **Unit Isolation**: Complete data separation between units
- **Session-based Authentication**: Secure web authentication with Symfony Security
- **Permission-based Access Control**: Granular permission control with individual user permissions

### SSH Security
- **Centralized Key Management**: No local authorized_keys files
- **Real-time Key Retrieval**: Keys are retrieved live with every SSH connection
- **Key Deactivation**: Immediate blocking of SSH keys possible
- **Audit Trail**: Tracking of all key accesses

### Data Security
- **Password Hashing**: Secure password storage with Symfony's Password Hasher
- **Input Validation**: Comprehensive validation of all inputs
- **SQL Injection Protection**: Doctrine ORM with prepared statements
- **CSRF Protection**: Built-in CSRF protection for forms

## 📊 Monitoring & Logging

### Health Checks
- **Server Health Monitoring**: Automatic monitoring of server connections
- **SSH Key Usage Tracking**: Tracking of key usage
- **Last Seen Timestamps**: Monitoring of server activity

### Audit Logs
- **User Activities**: Logging of all user actions
- **Key Access**: Logging of all SSH key retrievals
- **System Events**: Monitoring of system events

## 🚀 Production Deployment

### Environment Variables

```bash
# .env.local
APP_ENV=prod
APP_SECRET=your-production-secret
DATABASE_URL=mysql://user:password@host:port/shellock

# Production optimizations
composer dump-autoload --optimize --no-dev
npm run build
php bin/console cache:clear --env=prod
php bin/console cache:warmup --env=prod
```

### SSL/TLS Configuration

For production, a reverse proxy (nginx/Apache) with SSL termination should be used:

```nginx
server {
    listen 443 ssl;
    server_name shellock.example.com;

    ssl_certificate /path/to/cert.pem;
    ssl_certificate_key /path/to/private.key;

    location / {
        proxy_pass http://localhost:8000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

## 🤝 Contributing

1. Fork the repository
2. Create a feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'Add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

### Development Guidelines

- **Code Style**: PSR-12 for PHP, ESLint for JavaScript
- **Testing**: All new features must be covered with tests
- **Documentation**: Important changes must be documented
- **Security**: Security-related changes must be especially reviewed

## 📝 License

This project is under the MIT License.

## 🆘 Support & Troubleshooting

### Common Issues

**SSH keys are not being retrieved:**
1. Check server registration and API connection
2. Test API connection: `curl http://localhost:8000/api/ssh-keys/{serverId}/{username}`
3. Check SSH configuration: `sshd -t`
4. Verify server registration code and status

**Application won't start:**
1. Check PHP version: `php --version` (requires PHP 8.4+)
2. Check port conflicts: `netstat -tulpn | grep :8000`
3. Check disk space: `df -h`
4. Verify database connection in `.env.local`

**Database connection failed:**
1. Check MySQL/MariaDB status: `systemctl status mysql`
2. Check credentials in `.env.local`
3. Test database connection: `php bin/console doctrine:database:create`
4. Run migrations: `php bin/console doctrine:migrations:migrate`

### Debug Mode

```bash
# Debug logs
tail -f var/log/dev.log

# Symfony profiler (in dev mode)
# Available at /_profiler when APP_ENV=dev

# Database access
mysql -u your_user -p shellock

# Clear cache
php bin/console cache:clear

# Check routes
php bin/console debug:router
```

## 📞 Contact

For questions or issues, please create a GitHub Issue or contact the development team.

---

**Shellock** - Secure, centralized SSH access management for modern IT infrastructures.
