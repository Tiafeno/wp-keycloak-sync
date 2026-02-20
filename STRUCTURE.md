# Keycloak WP Login Project Structure

```
Plugin SSO/
├── keycloak-auth.php              # Main plugin file
│                                  # - Plugin registration
│                                  # - WordPress routes (admin, hooks)
│                                  # - Authentication
│                                  # - Password synchronization
│
├── includes/                       # Folder for reusable classes
│   ├── Logger.php                 # Log management class
│   │                              # - Singleton Logger
│   │                              # - Centralized log files
│   │                              # - Levels: INFO, ERROR, WARNING, DEBUG
│   │
│   └── Keycloak_API.php           # Class for Keycloak API calls
│                                  # - User authentication
│                                  # - Service account token
│                                  # - Search/create/edit users
│
├── logs/                           # Folder for log files
│   └── keycloak-auth.log          # Single log file containing all events
│                                  # (automatically created on first log)
│
├── README.md                       # Main documentation
│                                  # - Overview
│                                  # - Installation and configuration
│                                  # - Usage
│
├── config.example.php             # Configuration example
│                                  # - Default parameters
│                                  # - Utility functions
│                                  # - Security recommendations
│
├── KEYCLOAK_API.md                # Keycloak API documentation
│                                  # - Used endpoints
│                                  # - Parameters and responses
│                                  # - cURL examples
│
├── DEBUGGING.md                   # Debugging guide
│                                  # - How to read logs
│                                  # - Common issue diagnostics
│                                  # - Test script
│                                  # - Useful commands
│
└── .gitignore                      # Git ignore file
                                   # - Ignore logs/
                                   # - Ignore sensitive files
```

## File Details

### 1. **keycloak-auth.php** (670 lines)

Main plugin file. Contains:

- **Class `Keycloak_WP_Login`** (static)
  - WordPress hooks: `admin_menu`, `admin_init`, `authenticate`, `check_passwords`, `profile_update`, `after_password_reset`
  - Admin configuration
  - Authentication
  - Password synchronization
  - Plain-text password capture

### 2. **includes/Logger.php** (125 lines)

Singleton class for log management.

**Features:**
- Centralized logs in `logs/keycloak-auth.log`
- Log levels: INFO, ERROR, WARNING, DEBUG
- JSON-structured context
- Automatic timestamping
- Log deletion and reading

**Usage:**
```php
$logger = KCWP_Logger::getInstance();
$logger->info('Message', ['key' => 'value']);
$logger->error('Error', ['code' => 500]);
```

### 3. **includes/Keycloak_API.php** (260 lines)

Class for Keycloak API calls.

**Methods:**
- `validate_credentials()` - User authentication
- `get_service_account_token()` - Admin token
- `find_user_by_email()` - User lookup
- `create_user()` - User creation
- `reset_password()` - Password change

**Encapsulation:** All HTTP requests are isolated here, making testing and maintenance easier.

### 4. **logs/keycloak-auth.log** (generated)

Single log file containing all events.

**Format:**
```
[YYYY-MM-DD HH:MM:SS] [LEVEL] Message | Context: {...}
```

**Example:**
```
[2024-02-18 15:30:45] [INFO] Authentication successful | Context: {"user_id":1,"email":"user@example.com"}
[2024-02-18 15:31:12] [ERROR] Incomplete Keycloak configuration
```

---

## Architecture & Patterns

### Singleton Pattern

The logger uses the Singleton pattern to ensure a single instance:

```php
$logger = KCWP_Logger::getInstance();
```

### Separation of Concerns

The code is organized by responsibility:

- **keycloak-auth.php**: WordPress business logic
- **Logger.php**: Log management
- **Keycloak_API.php**: Keycloak API integration

This allows:
- Better testability
- Class reusability
- Easier maintenance

### Error Handling

All API calls include:
- WP error handling (`is_wp_error`)
- HTTP response codes
- Error logging
- Detailed error messages

---

## Data Flow

### 1. User Authentication

```
WordPress login form
    ↓
authenticate_with_keycloak()
    ↓
KCWP_Keycloak_API->validate_credentials()
    ↓
Keycloak API call (Resource Owner Password)
    ↓
Response (token or error)
    ↓
WordPress user verification
    ↓
Login or error
    ↓
[LOG] → keycloak-auth.log
```

### 2. Password Synchronization

```
User changes password
    ↓
check_passwords() captures the password
    ↓
profile_update() or after_password_reset()
    ↓
sync_password_to_keycloak()
    ↓
KCWP_Keycloak_API->get_service_account_token()
    ↓
KCWP_Keycloak_API->find_user_by_email()
    ↓
KCWP_Keycloak_API->reset_password()
    ↓
[LOG] → keycloak-auth.log
```

### 3. User Provisioning

```
New login (plugin disabled)
    ↓
ensure_user_exists_in_keycloak()
    ↓
Look up WordPress user
    ↓
Obtain admin token
    ↓
Look up Keycloak user
    ↓
If not found → KCWP_Keycloak_API->create_user()
    ↓
[LOG] → keycloak-auth.log
```