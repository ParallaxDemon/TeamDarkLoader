# TeamDarkLoader — strict server-only SDK activation

The loader's GitHub Actions workflow checks out the latest
`ZayYadav/ParallaxSDK:TeamDarkSDK`, rebuilds the
`TeamDarkCore-release.aar`, injects that AAR, and assembles and signs the APK.

## SDK changes included by this build

- Removed external encrypted activation backups and auto-restore.
- Strict fresh online activation after every process restart. No cached
  `activated=true` preference can establish an authorized native session.
- New native-generated one-time nonce; the server's signed request ID must
  exactly match the native SHA-256 of this challenge.
- Native independent ECDSA signature validation, AES-GCM decryption and
  payload checks (actual package, app certificate digest, Keystore device
  fingerprint, request ID, server time and 30-minute max lease).
- Native in-memory lease expiry checks using both monotonic and wall time.
- Fail closed on invalid/offline/expired/unsigned responses, tampering or
  wrong device binding; Java response fields cannot waive JNI verification.
- Native-masked panel endpoint and public signing key. The panel's private
  ECDH/signing keys stay on the server.
- Server panel source now rejects legacy v1/v2 API requests and mandates
  v3; **deploy PHP server changes separately** before relying on this policy.

## Limitations

No client-side Android APK, obfuscator or C++ JNI library is mathematically
unpatchable, including with AI-assisted reverse engineering. High-value
features should be authorized by backend services for every sensitive
operation; server-verified Play Integrity is an optional additional signal
for compatible distributions.

The Google OAuth Auth Tab and native Google Play Services routing remain
as before. They support legitimately registered clients; **no SDK can
guarantee Google login for every unrelated app or spoof BGMI's OAuth
package/signing client identity**.

## Release verification

Compile both `TeamDarkCore-release.aar` and TeamDarkLoader debug/release
APKs. Verify native .so packaging and APK signing. These checks establish
build integrity only; testing a live server and device login is still required.

Security design: `ParallaxSDK/TeamDarkSDK/BLACK-OPNE/STRICT_SERVER_ACTIVATION.md`.
