# Keycloak API Documentation

This document describes the Keycloak API calls used by the plugin.

## Used Endpoints

### 1. User Authentication (Resource Owner Password Credentials)

**Endpoint:** `/realms/{realm}/protocol/openid-connect/token`

**Method:** `POST`

**Description:** Validates a user's credentials and returns an access token.

**Request body:**

```json
{
  "grant_type": "password",
  "client_id": "wp-login",
  "username": "user@example.com",
  "password": "user-password",
  "client_secret": "optional-secret"
}
```

**Response (200 OK):**

```json
{
  "access_token": "eyJhbGci...",
  "expires_in": 300,
  "refresh_expires_in": 1800,
  "token_type": "Bearer",
  "scope": "openid profile email"
}
```

**Error cases:**

- `401 Unauthorized`: Invalid credentials
- `400 Bad Request`: Client not found

**Class:** `KCWP_Keycloak_API->validate_credentials()`

---

### 2. Get a Service Account Token (Client Credentials)

**Endpoint:** `/realms/{admin_realm}/protocol/openid-connect/token`

**Method:** `POST`

**Description:** Obtains an access token for administration operations via a service account.

**Request body:**

```json
{
  "grant_type": "client_credentials",
  "client_id": "admin-cli",
  "client_secret": "admin-secret"
}
```

**Response (200 OK):**

```json
{
  "access_token": "eyJhbGci...",
  "expires_in": 300,
  "token_type": "Bearer"
}
```

**Class:** `KCWP_Keycloak_API->get_service_account_token()`

---

### 3. Search for a User by Email

**Endpoint:** `/admin/realms/{realm}/users?email={email}&exact=true`

**Method:** `GET`

**Headers:**

```
Authorization: Bearer {admin_token}
```

**Description:** Searches for a Keycloak user by their exact email address.

**Query parameters:**

- `email`: Email address to search for
- `exact`: `true` for exact match

**Response (200 OK):**

```json
[
  {
    "id": "f47ac10b-58cc-4372-a567-0e02b2c3d479",
    "username": "user123",
    "email": "user@example.com",
    "firstName": "John",
    "lastName": "Doe",
    "enabled": true,
    "emailVerified": true,
    "createdTimestamp": 1708251045000
  }
]
```

**Empty response (200 OK):**

```json
[]
```

**Class:** `KCWP_Keycloak_API->find_user_by_email()`

---

### 4. Create a User

**Endpoint:** `/admin/realms/{realm}/users`

**Method:** `POST`

**Headers:**

```
Authorization: Bearer {admin_token}
Content-Type: application/json
```

**Description:** Creates a new user in Keycloak with their password.

**Request body:**

```json
{
  "username": "user123",
  "email": "user@example.com",
  "firstName": "John",
  "lastName": "Doe",
  "enabled": true,
  "emailVerified": true,
  "credentials": [
    {
      "type": "password",
      "value": "user-password",
      "temporary": false
    }
  ]
}
```

**Response (201 Created):**

The response typically only contains a `Location` header with the new user's ID.

**Error cases:**

- `400 Bad Request`: Invalid data (e.g. email already exists)
- `401 Unauthorized`: Invalid or expired token
- `403 Forbidden`: Insufficient permissions

**Class:** `KCWP_Keycloak_API->create_user()`

---

### 5. Reset a User's Password

**Endpoint:** `/admin/realms/{realm}/users/{user_id}/reset-password`

**Method:** `PUT`

**Headers:**

```
Authorization: Bearer {admin_token}
Content-Type: application/json
```

**Description:** Changes the password of an existing user.

**Request body:**

```json
{
  "type": "password",
  "value": "new-password",
  "temporary": false
}
```

**Response (204 No Content):**

No content in the response, just the HTTP success code.

**Error cases:**

- `400 Bad Request`: Invalid user ID
- `401 Unauthorized`: Invalid or expired token
- `403 Forbidden`: Insufficient permissions
- `404 Not Found`: User not found

**Class:** `KCWP_Keycloak_API->reset_password()`

---

## Critical Configuration Points

### Authentication client (`wp-login`)

- **Type:** Public
- **Standard Flow Enabled:** enabled
- **Direct Access Grants Enabled:** enabled (for Resource Owner Password Credentials)
- **Service Accounts Enabled:** not required
- **Valid Redirect URIs:** `https://your-wordpress.com/*`

### Administration client (`admin-cli`)

- **Type:** Confidential
- **Service Accounts Enabled:** enabled
- **Client Authenticator:** Client ID and Secret
- **Required roles:**
  - `realm-admin` or
  - `manage-users`, `manage-passwords`, `query-users` at minimum

---

## Production Error Handling

### Common errors and solutions

| Error | Cause | Solution |
|-------|-------|----------|
| `401 Unauthorized` | Expired token | Generate a new token |
| `400 Bad Request` | Email already exists | Check if user exists |
| `403 Forbidden` | Insufficient permissions | Check service account roles |
| `404 Not Found` | User does not exist | Create the user first |
| Connection timeout | Keycloak server unreachable | Check the base URL and firewalls |

### Timeouts

- **Network timeout:** 15 seconds (configurable)
- On error, the plugin records the message in the logs

---

## Security

### Recommendations

1. **Always use HTTPS** with valid certificates
2. **Never expose** secrets in production
3. **Configure CORS** on Keycloak if used from a different domain
4. **Restrict access** to the administration API by IP or firewall
5. **Monitor logs** to detect hacking attempts
6. **Enable 2FA** on Keycloak administrator accounts

### SSL Verification

By default, the plugin accepts self-signed SSL certificates (`sslverify = false`).

**In production:** Enable SSL verification by modifying `wp_remote_*` calls to pass `'sslverify' => true`.

---

## Integration Examples

### Authenticating a user with curl

```bash
curl -X POST \
  'https://keycloak.example.com/realms/my-realm/protocol/openid-connect/token' \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  -d 'grant_type=password&client_id=wp-login&username=user@example.com&password=user-password'
```

### Getting admin token

```bash
curl -X POST \
  'https://keycloak.example.com/realms/master/protocol/openid-connect/token' \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  -d 'grant_type=client_credentials&client_id=admin-cli&client_secret=your-secret'
```

### Searching for a user

```bash
curl -X GET \
  'https://keycloak.example.com/admin/realms/my-realm/users?email=user@example.com&exact=true' \
  -H 'Authorization: Bearer YOUR_ADMIN_TOKEN'
```
