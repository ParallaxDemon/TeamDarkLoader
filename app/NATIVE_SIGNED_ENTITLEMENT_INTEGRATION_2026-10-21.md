# TeamDarkLoader native signed runtime enforcement integration

Rebuild **latest** `ZayYadav/ParallaxSDK` `TeamDarkSDK` release AAR
inside the Loader CI workflow. This build includes a native C++ entitlement
gate for the virtual app runtime, separate from optional licensed features.

## Current Parallax1 / Parallax2 / Parallax3 security ABI

The current SDK source uses:
- `src/main/cpp/Parallax1.cpp`: sole native license/session and native runtime
  entitlement validation, independent ECDSA signature + AES-GCM verification,
  current APK signer/UID + hardware-backed Android Keystore proof where available.
- `src/main/java/top/niunaijun/blackbox/core/Parallax1.java`: JNI-only
  method declarations. No Java implementation returns an authorized session.
- `src/main/java/android/MetaCore/Parallax2.kt`: HTTPS transport / ephemeral
  key exchange and UI-safe parsing. Java plaintext success alone cannot mint
  a native session; all accepted grants are native verified.
- `src/main/java/top/niunaijun/blackbox/compat/auth/Parallax3.java`:
  short-lived, signed grant carrier for server/guest processes.
- `RNative.java` retains VM hooks only; legacy authorization natives were
  removed to prevent alternate acceptance methods.

**Unchanged:** `libbgmi.so` download, file path, update checks and loading.
This SDK hardening does not modify the BGMI native module or its flow.

## Critical compatibility rules

- On first successful host online activation, ECDSA-signed feature/runtime
  grant is atomically persisted (<=2KiB) and each virtual/server process
  independently checks ECDSA signature, real host signing SHA-256, Android
  UID, device Android Keystore proof and <=300-second expiry.
- All four optional flags remain OFF unless granted by server; a valid
  all-OFF grant can still authorize basic virtual runtime functionality.
- The virtual guest now imports its signed grant BEFORE `RNative.init()`.
  JNI entry points `init`, `addIORule`, `enableIO` and `hideXposed`
  independently deny operations without the current signed core runtime
  entitlement. This prevents only patching a Java startup flag from
  enabling native virtualization hooks.
- Lower-level virtual Binder service methods check the native grant
  before creating guest processes, launching activities, installing APKs,
  scheduling new jobs, enabling XP modules or starting guest services.
- Cleanup/uninstall and normal callbacks are not blocked.
- Renewal transport failures do not invalidate an already verified
  unexpired grant and do not extend its original expiry.
- Never treat a Java `activated=true` boolean as entitlement: the C++
  grant is mandatory at the service boundary.

## Limitations / remaining production blockers

- Android virtual engine service implementations still run in Java; a
  completely rewritten hostile APK/OS could tamper with local checks.
  Keep privileged backend results server-authorized.
- Release signing JKS/passwords and one SDK license string were
  disclosed in public source; rotate these with migration planning.
- Independently download-executed `libbgmi.so` needs a server-signed
  version/ABI/SHA256 manifest before being trusted.
- Do not claim Google, Facebook or Twitter logins will succeed for every
  unrelated third-party app. Official OAuth client registration applies.
- CI compilation is not a physical-device guest/Binder/renewal test.
  Test Android 8–16, valid and expired leases, bad signing cert,
  guest OAuth callback, signal loss during renewal and native artifact
  integrity before promoting to production.
- These changes don't silently upload device photos/files/contact
  information for suspicion reports. Use bounded signed request audit
  records and lawful support processes.

Full SDK audit: `TeamDarkSDK/NATIVE_RUNTIME_ENFORCEMENT_AUDIT_2026-10-21.md`.
