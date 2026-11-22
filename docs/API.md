# REST v3 API and mobile enrollment

Base path is `/pbxcore/api/v3/module-qr-provisioning`. Administrative calls use the native MikoPBX **administrator access JWT** in the Authorization header. Requests with API keys or no administrator JWT are denied by the module, including localhost calls. Create and QR re-render use an application/json object. The module accepts both HTTP and HTTPS and uses the scheme reported by the PBX web server in its QR links. Use HTTP only on a trusted VPN or private network. The API appears under the module tags in MikoPBX’s OpenAPI documentation when enabled. Core 2026.9.5 renders its default JSON envelope for raw responses. The [standalone OpenAPI contract](openapi.json) specifies the actual PNG, XML and enrollment JSON media types.

| Method and path | Operation |
| --- | --- |
| `GET /accounts/` | List SIP accounts and endpoint metadata. Passwords are excluded |
| `GET /profiles/` | List profiles, modes and capabilities |
| `POST /requests/` | Create a QR or Groundwire manual guide. Response includes base64 `qr_png` for QR profiles |
| `GET /requests/?employee=12` | List the current administrator’s active tokens for employee ID 12 |
| `GET /requests/{id}` | Read owned request status and timestamps |
| `POST /requests/{id}:qr` | Render an owned active request as image/png. Supply `token` for secure requests or `allow_sensitive: true` for direct credential QR |
| `DELETE /requests/{id}` | Revoke an owned token and return current status |
| `POST /enrollments/` | Exchange a custom app token for raw schema v1.0 JSON |
| `GET /qr-provisioning/linphone/{token}` relative to the host | Exchange a Linphone token for native XML via the module’s Nginx alias |

The last entry forwards to the OpenAPI action `GET /enrollments:linphone`. That REST action takes its token from a private FastCGI variable set by the alias. It does not accept the token from the query string or a request header.

## Administrator example

```http
POST /pbxcore/api/v3/module-qr-provisioning/requests/ HTTP/1.1
Authorization: Bearer ADMINISTRATOR_ACCESS_JWT
Content-Type: application/json

{
  "employee": "12",
  "profile": "custom",
  "mode": "token",
  "transport": "tls",
  "server": "sip.example.com",
  "port": 5061,
  "caller_id_method": "p_preferred_identity",
  "voicemail_number": "*90",
  "expires_in": 1440,
  "copy": true
}
```

On success the API returns HTTP 201 with `result`, `data`, and `messages`. `data` includes request `id`, `employee`, `profile`, `mode`, `state`, Unix-second `created_at` and `expires_at`, and `qr_png`. The optional `copy_data` is present only when the request sets `copy: true`. For token mode, it contains the enrollment link. For direct credential QR or copy-enabled manual setup, the administrator must also set `allow_sensitive: true`. Groundwire returns `manual` with nonsecret settings and no QR. An authorized copy may contain the password.

An enrollment token defaults to 1440 minutes (24 hours) and accepts 1–1440 minutes. A request is bound to the selected employee’s extension and SIP peer. The employee’s current credential is read only for authorized direct issuance or a valid token exchange. Re-rendering a secure image requires the original bearer value because the server stores its SHA-256 hash. Request IDs alone do not authorize enrollment. Errors use the Core envelope. An absent, expired, used, revoked, wrong-profile, or no-longer-bound token returns 404. Rate-limited calls return 429.

## Custom application example

The QR contains an enrollment URL such as `http://10.20.30.40:8080/pbxcore/api/v3/module-qr-provisioning/enrollments#TOKEN`. The fragment keeps the bearer value out of the HTTP request URL. The app should parse the QR itself, check its origin against the configured PBX, and make a single POST with the fragment in the JSON body. The origin comparison should use a trusted configuration established before scanning. Enable HTTP only for a known VPN origin in that configuration.

```javascript
async function enroll(scannedText, configuredPbxOrigin, allowVpnHttp = false) {
  const url = new URL(scannedText);
  const approved = new URL(configuredPbxOrigin);
  const expected = '/pbxcore/api/v3/module-qr-provisioning/enrollments';
  const token = url.hash.slice(1);
  const allowedScheme = url.protocol === 'https:' || (allowVpnHttp && url.protocol === 'http:');
  if (!allowedScheme ||
      url.origin !== approved.origin || url.username || url.password || url.search ||
      url.pathname !== expected || !/^[a-f0-9]{64}$/.test(token)) {
    throw new Error('Unexpected enrollment URL');
  }

  const response = await fetch(url.origin + expected + '/', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ token }),
    cache: 'no-store',
    credentials: 'omit',
    redirect: 'error'
  });
  if (!response.ok) throw new Error('Enrollment failed: ' + response.status);
  const config = await response.json();
  if (config.schema_version !== '1.0') throw new Error('Unsupported SIP configuration version');

  // Validate the complete schema, then save the password in the device keychain.
  // Pass the auth username independently of the address-of-record username.
  return config;
}
```

Use the device’s trusted TLS store, or provision a verified certificate/CA through a managed app configuration. Store the password in the platform keychain and keep the body, token, URL, and QR out of app telemetry. If verification or persistence fails after redemption, an administrator needs to issue a new QR. Automatic retry after an ambiguous network failure is unsafe for single-use enrollment.

The token is not device-bound. A managed deployment can add device public-key proof and operator confirmation to a future version. Binding an arbitrary key on first scan would still allow the first QR holder to claim it.

