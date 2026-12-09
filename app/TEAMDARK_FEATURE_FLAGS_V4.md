# TeamDarkLoader — SDK v4 server-controlled feature licenses

CI builds the latest `ParallaxSDK/TeamDarkSDK` AAR and packages it in
`libTeamDarkCore.so` with this Loader's `libTeamDarkLoader.so`.

The panel's new Generate/Edit License screens expose **four OFF-by-default
switches**:

1. Floating NOVA control window
2. Facebook login compatibility bridge
3. Twitter/X login compatibility bridge
4. Google login compatibility bridge

These control the SDK-owned overlays and OAuth/provider integration.
They do **not** change or impersonate third-party OAuth clients. Official
providers remain responsible for account credentials and acceptance.

The panel signs an independent, short-lived ECDSA grant, cryptographically
bound to the installed host APK signer, process UID, Keystore device key,
session and expiry. In SDK guest processes the grant is imported from private
preferences but **verified in JNI**; a patched Java `true` boolean does not
grant a signed capability. A new online activation is needed to renew after
up to 300 seconds. A guest can retain a previously signed grant until its
verified expiry; this is not instantaneous revocation.

## Deployment checklist

- Deploy updated PHP `CryptoV3.php`, `connect.php`, `generate_ui.php` and
  `keyEdit.php` together with their existing dependencies and database.
  GitHub commits **do not** update a live shared-hosting panel.
- Configure each license to `SPECIFIC` package, `SPECIFIC` signing SHA-256,
  active device binding, and choose authorized feature switches.
- **The signed grant requires SDK version 4; old SDK versions are rejected.**
- Signing JKS/passwords are still present in this public repository. Rotate
  them with an upgrade strategy, relocate CI signing secrets and invalidate
  the leaked license key. Otherwise repackaging protections are weakened.
- Test with real phones, including offline/expired grants, fake prefs,
  tampered ciphertext/signatures, app package/signing mismatch and browser
  callback routing. Compile/signing success does not prove end-to-end login.
- Existing panel audit logs track server-rejected licenses/device proofs
  and replay attempts; no unconsented personal data collection is added.
  Modified clients that never contact the server cannot be forced to report.

Full feature and security design:
`ParallaxSDK/TeamDarkSDK/FEATURE_ENTITLEMENTS_V4.md`.
