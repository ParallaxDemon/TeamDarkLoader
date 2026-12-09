# Loader integration — Parallax native-only SDK trust (2026-10-21)

This Loader's CI rebuilds `ZayYadav/ParallaxSDK` branch `TeamDarkSDK`
into `TeamDarkCore-release.aar` and packages its signed native library.

## Server authority

- `top.niunaijun.blackbox.core.Parallax1`: JNI-only authorization API.
  The single compiled `Parallax1.cpp` independently checks the panel's
  ECDSA signature, decrypted AES-GCM lease, nonce binding, actual installed
  host certificate SHA-256, Android process UID, Keystore device proof,
  feature mask and time/monotonic expiry.
- `android.MetaCore.Parallax2`: Kotlin HTTP/ECDH transport only; it cannot
  authorize operations with a Java boolean, preferences or fake JSON.
- `top.niunaijun.blackbox.compat.auth.Parallax3`: transports a short-lived
  **already signed** capability to guest/server processes, where it is
  verified again by the native Parallax1 gate.
- The existing `RNative` remains only for virtual machine hooks; its
  obsolete, unregistered activation native methods are removed.
- Virtual process creation, Binder ActivityManager/PackageManager
  operations, job scheduling, XP-module control and JNI runtime/IO hooks
  require native signed authorization; optional Floating/Google/Facebook/
  Twitter SDK bridges require individually signed feature bits.
- The legacy Java `ServerFeatureGate` is a forwarding facade only, not
  an authority. Old duplicate `SecureSdkApiClient.kt` is deleted.
- Native JNI class names are preserved by `@Keep` so R8 won't silently
  break JNI registration.

**Unchanged:** the Loader's `TeamDark5` download, storage, update and
`libbgmi.so` load path were not edited in this integration.

**Operational limitations:** A determined attacker controlling the device
and replacing the app's Java/native code can still patch local behavior;
privileged backend operations must check the license at the server on
every request. Do not mistake obfuscation or native code for an absolute
proof of integrity. Google/social provider acceptance still follows
official OAuth registration and Play/device requirements.

**Production blockers:** the Loader signing JKS/password and embedded
activation key were exposed in public source and need planned rotation.
Deploy updated PHP v4 Panel separately; repository commits do not deploy
a live server. Real Android device tests (guest process startup/OAuth,
license renewal, expiry, wrong signature, server outage) remain required.

## Native session-binding regression (2026-10-21)

- The separate ECDSA-signed feature capability now names the **same 32-character
  session ID** returned by the authenticated AES-GCM activation envelope.
  JNI independently extracts the accepted ID from the decrypted response and
  compares it both before and after grant signature verification. Same-device
  grants from a different server session cannot silently replace permissions.
- A newly accepted native session clears stale feature bits before the current
  grant is validated. The JNI result is copied under its mutex to avoid a
  concurrent C++ authorization-state read.
- The SDK and Loader CI both run the native-session contract check before
  building release binaries. These checks are static and do not replace a
  real Android device and deployed-panel test.
- For private cross-repository builds, configure the Loader Actions secret
  `PARALLAX_SDK_READ_TOKEN` with **read-only Contents** access to
  `ZayYadav/ParallaxSDK`; the default `GITHUB_TOKEN` cannot read a different
  private repository. Never put that token into source, logs or an APK.
