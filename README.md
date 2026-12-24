# QR Provisioning for MikoPBX

ModuleQRProvisioning adds a **QR Provisioning** tab to saved employee records. Opening the tab displays the active one-time QR or creates one when needed. Each employee has one current QR record, shared across profiles and administrators. **Refresh QR** replaces that record and invalidates the old one-time code. Additional provisioning profiles are available from the module menu.

## Install and use

1. Open MikoPBX **2026.8.2 or later** at its HTTP or HTTPS address. The module targets PHP 8.4 and was checked with Core 2026.8.2 and 2026.9.5.
2. In **Modules → Upload Module**, select `ModuleQRProvisioning.zip`, then enable **QR Provisioning**. The package includes QR encoder dependencies.
3. Open a saved account under **Employees** and select the **QR Provisioning** tab. Confirm the SIP host and port reachable by the phone. Use **Refresh QR** after editing the settings.
4. Linphone is selected first on both pages. A code works only in the application it was created for: Linphone reports an invalid URI for a Custom Mobile Application code. For secure enrollment, scan within the intended application. For Groundwire, follow the on-screen manual setup and choose Caller ID Method in its advanced account settings.

The employee table shows the server, port and transport a new code will contain, after the saved server defaults are applied. With the transport left on Automatic, accounts that allow more than one transport get UDP. If phones connect from outside your network, check which port your router forwards and set the transport to match.

Enrollment links use the same scheme, host and web port used to open the PBX. When using HTTP over a VPN, the phone also needs access to that address through the VPN. HTTP itself leaves the token and SIP password unencrypted. The SIP host, transport and port are independent of the web connection.

From the employee tab, an administrator can email the active one-time QR as a PNG to the employee's saved address. The PBX uses the SMTP transport configured in **Mail and Notifications**. The attachment is kept in memory during sending. Email notifications must be enabled.

## Profile support

| Profile | Output | Caller ID Method | Evidence |
| --- | --- | --- | --- |
| Custom Mobile Application | One-time HTTP/HTTPS enrollment or direct JSON QR | All four values, defaults to P-Preferred-Identity | Module contract and local tests |
| VitalPBX Mobile | Direct QR with legacy `scloc: ` payload | — | Supplied February 2023 example and local serializer test. Current VitalPBX Connect compatibility is unknown |
| Groundwire | Manual SIP account settings with optional authorized password copy | Set manually, defaults to P-Asserted-Identity in the guide | Official Groundwire account and advanced settings guides |
| Linphone | One-time HTTP/HTTPS QR link returning native remote provisioning XML | — | Official provisioning XML and mobile QR behavior. May replace the first SIP account |
| Generic SIP | `sip:` or `sips:` URI | — | RFC 3261 URI. Suitable for addressing an extension. Account credentials are entered separately |

Linphone has been tried on a mobile phone against a live PBX. The other profiles have not been exercised on third-party devices. [Compatibility notes and test steps](docs/COMPATIBILITY.md) · [API and enrollment examples](docs/API.md) · [Custom JSON schema](docs/provisioning.schema.json) · [Türkçe](README.tr.md)

## Theming

Both pages keep the light Semantic UI look by default. The employee tab is a separate framed page, so it also loads the PBX's `css/custom.css`. A theme there can override the variables at the top of `provisioning.css` for both pages. Use a more specific selector, because the module's stylesheet loads later:

```css
body #qr-provisioning-ui {
    --qr-panel: #4a4a4a; --qr-input: #3a3a3a; --qr-selected: #6a6a6a;
    --qr-text: #fff; --qr-muted: #d6d6d6; --qr-border: #7a7a7a;
    color-scheme: dark;
}
```

The QR image always keeps a white background so that scanners can read it.

## Security and lifecycle

- An enrollment QR is a bearer credential. It is valid for up to 24 hours by default and can be set to 1–1440 minutes. The first successful redemption consumes it. The QR itself provides no identity or device verification. [3CX V20 duration reference](https://www.3cx.de/forum/threads/qr-code-ablaufzeit-v20.121547/)
- Treat direct QR PNGs and any copied credential data like the SIP password. Clearing the preview removes the image and provisioning data from the page. It cannot erase downloaded images or clipboard contents.
- Token revocation or a SIP password change blocks unused enrollment codes. A previously provisioned device retains the password it received.
- Disabling the module removes its UI and API and revokes outstanding tokens. Removing the module normally removes its settings data. The MikoPBX keep-settings option can retain module metadata. The module never writes to employee accounts or PJSIP settings.

## Development and verification

Run `composer install --no-dev`, then `php tests/run.php`. Use `php tests/core-contract.php /path/to/Core` with a PHP 8.4 CLI, Phalcon and PDO SQLite. The source-level test uses temporary/in-memory fixtures and no live PBX data. After editing the JavaScript, transpile `public/assets/js/src/` to `public/assets/js/`. Run `python tools/package.py` to build the ZIP from the module root.

