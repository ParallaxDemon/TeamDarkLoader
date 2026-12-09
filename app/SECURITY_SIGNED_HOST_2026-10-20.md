# TeamDarkLoader integration — 2026-10-20 signed-host security audit

The `TeamDarkLoader` build workflow rebuilds the latest
`ZayYadav/ParallaxSDK:TeamDarkSDK` native AAR before releasing the APK.

## Included SDK changes

- JNI verifies actual running host package name and process UID.
- JNI independently obtains the **current installed APK signer** from
  PackageManager (rather than trusting a Kotlin/Java caller-supplied hash);
  validates its SHA-256 against the signed server response.
- The native lease checks signing identity again on status queries.
- Native ECDSA + AES-GCM, fresh one-time nonce, device key binding and lease
  expiry checks remain mandatory.
- High-level SDK `launchApk`, `startActivity` and `installPackageAsUser`
  operations require an authorized, non-expired native server lease.
- Unverified loading of optional `noBackupFilesDir/native/TeamDark.so`
  is removed; APK's `libTeamDarkCore.so` still loads. The separate
  `libbgmi.so` one-attempt loader is unchanged.
- SDK panel source rejects `ANY` host package, `ANY` or auto-enrolled
  signing SHA-256, and disabled device-key binding. **This panel source is
  not automatically deployed to shared hosting by building this APK.**

## Strict short-lived server lease

The final SDK now accepts a **maximum 300-second server-signed lease**.
The live v3 PHP panel source likewise caps each session at five minutes
and rejects permissive package/signing policies. It requires explicit
`SPECIFIC` host package and signing SHA-256 plus enabled device binding.
The operator **must migrate panel license records and deploy the PHP
changes**. NoRule cannot safely reuse an earlier offline backup or a
locally patched Java success flag. A server outage results in denial when
renewal fails or the lease expires.

The SDK's host-main activity, APK install, and APK launch gates are kept
separate from guest-process OAuth callback dispatch, because a guest
process has no access to host-main JNI lease memory.

## Production blockers

1. This public NoRule repository still includes an exposed release JKS and
   plaintext signing credentials. Rotate the key and move secrets out of
   GitHub/source history before treating signature binding as production grade.
2. The embedded activation key is visible to anyone with source access;
   rotate/revoke it on the panel and provision securely.
3. Ensure the live license record is explicitly configured for
   `package_mode=SPECIFIC` and `signing_mode=SPECIFIC` with the NEW real
   host signing SHA-256, and device binding enabled, before deploying the
   strict PHP. Otherwise the panel intentionally denies activation.
4. Test JNI application/package/UID/signer checks on real phones before
   promoting release; CI compiling the AAR and APK is not an end-to-end test.
5. Strong protection for chargeable functionality requires authorization
   checks on the server for each privileged operation, not merely JNI gates.
   A patched client cannot be made categorically uncrackable.

Security report:
`ParallaxSDK/TeamDarkSDK/BLACK-OPNE/SECURITY_AUDIT_SIGNED_HOST_2026-10-20.md`.
