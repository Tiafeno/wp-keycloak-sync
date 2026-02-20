# Keycloak Realm Sync for WordPress

Authenticate WordPress users with Keycloak (OpenID Connect) and automatically synchronize users into a Keycloak realm upon login.

## Description

**Keycloak Realm Sync for WordPress** integrates WordPress authentication with Keycloak using OpenID Connect (OIDC).  

The plugin enables Single Sign-On (SSO) and automatically synchronizes users with a specified Keycloak realm during login.

It is designed for enterprise environments, microservices architectures, and any infrastructure requiring centralized Identity and Access Management (IAM).

---

## Features

- [x] OpenID Connect (OIDC) authentication with Keycloak
- [x] WordPress login via Keycloak SSO
- [x] Automatic user creation in WordPress from Keycloak identities
- [x] Automatic synchronization of users into a Keycloak realm on login
- [ ] Profile synchronization (email, first name, last name)
- [ ] Role mapping from Keycloak roles to WordPress roles
- [ ] JWT validation and signature verification
- [ ] Secure OAuth2 flow
- [x] Admin configuration panel inside WordPress
- [x] Compatible with modern Keycloak versions

---

## Requirements

- WordPress 5.0+
- PHP 8.1+
- Keycloak 12+

No external depandency (composer, npm, etc.)

---

## Installation

1. Upload the plugin folder to `/wp-content/plugins/`
2. Activate the plugin through the "Plugins" menu in WordPress
3. Navigate to **Settings → Keycloak Realm Sync**
4. Configure:
   - Keycloak Server URL
   - Realm name
   - Client ID
   - Client Secret
   - Admin Client ID
   - Admin Client Secret
   - Admin Realm (master)
   - Enabled (Active SSO Authentification)
5. Save settings
6. Test authentication

