# NOVA Desktop — TeamDarkLoader SDK integration

The TeamDarkLoader GitHub Actions workflow builds the latest TeamDarkCore AAR from ZayYadav/ParallaxSDK:TeamDarkSDK, then packages the AAR into the signed release APK.

## New in this build
- Windows-11-inspired compact draggable **◇ NOVA · CONTROL ≡** mini-bar instead of circular P badge.
- Tablet-style *panel width only* (does not spoof iPad/device identity or change the game's camera/FOV).
- UI Choreographer FPS count (not actual game FPS), battery status and actual screen refresh readout.
- Auto/60/90/120 Hz display preference when available at current resolution; no game FPS cap changes.
- Window-scoped brightness and Keep Awake, both restored on detach.
- Quiet mini-bar, aqua/violet theme, scrollable panel, saved position.
- SDK-owned self identity/HMAC/EC key rotations with confirmation and Keystore; no guest account/security changes.
- Copy diagnostics, reset NOVA UI settings, hide for process session.

FloatingSdkControls remains the source-compatible API and delegates to NovaControlCenter at virtual activity resume/pause.
BGMI's existing verified libbgmi.so one-attempt native loader and Google Auth Tab remain unchanged.

**Validation note:** successful CI compilation does not prove that a game using Vulkan/SurfaceView exposes the Activity decor above the rendered scene. Confirm on-device and inspect logcat for any activity-specific failures.

SDK feature source commit: 6938e4b285423e194962bfe66841a7af8bb3530a.
