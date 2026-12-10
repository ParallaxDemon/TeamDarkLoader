package com.parallax.box;

import android.content.Context;
import android.content.pm.PackageInfo;

import com.parallax.box.entity.pm.InstallResult;
import f.b.c4;
import f.b.q;
import f.b.v3;

import java.io.File;
import java.util.List;

/**
 * Public compatibility facade for the fresh (hardened) ParallaxBox AAR.
 *
 * The shipped SDK repackages its internal core to c4 and keeps only the
 * net_62v/top/niunaijun/com.vcore entry points. This facade maps the loader's
 * stable API onto that core so the RDX loader keeps compiling and running
 * against the latest AAR without carrying an old SDK binary.
 */
public final class ParallaxBoxCore {

    private static final ParallaxBoxCore sInstance = new ParallaxBoxCore();

    private ParallaxBoxCore() {}

    public static ParallaxBoxCore get() {
        return sInstance;
    }

    public static ParallaxBoxCore getInstance() {
        return sInstance;
    }

    public static Context getContext() {
        return c4.getContext();
    }

    public static void setEnableDaemonService(boolean enabled) {
        c4.setEnableDaemonService(enabled);
    }

    public void addAppLifecycleCallback(q callback) {
        c4.get().addAppLifecycleCallback(callback);
    }

    public void removeAppLifecycleCallback(q callback) {
        c4.get().removeAppLifecycleCallback(callback);
    }

    public static void setHideRoot(boolean enabled) {
        c4.setHideRoot(enabled);
    }

    public static void setHideXposed(boolean enabled) {
        c4.setHideXposed(enabled);
    }

    public static String getInMemoryPluginPayload() {
        return c4.getInMemoryPluginPayload();
    }

    public static String resetVirtualDeviceIdentity() {
        return c4.resetVirtualDeviceIdentity();
    }

    public static boolean loadCustomLibrary(String pathOrName) {
        return com.parallax.box.core.NativeSdkBridge.loadCustomLibrary(pathOrName);
    }

    public boolean unlockLoaderLoginGate(String key) {
        return LoaderSessionGate.a5(getContext(), key);
    }

    public Thread.UncaughtExceptionHandler getExceptionHandler() {
        return c4.get().getExceptionHandler();
    }

    public void setExceptionHandler(Thread.UncaughtExceptionHandler handler) {
        c4.get().setExceptionHandler(handler);
    }

    public void ensureInitialized(Context context) {
        c4.get().ensureInitialized(context);
    }

    public void init(Context context) {
        c4.get().init(context);
    }

    public void doAttachBaseContext(Context context) {
        c4.get().doAttachBaseContext(context);
    }

    public void doCreate(Context context) {
        c4.get().doCreate(context);
    }

    public void doCreate() {
        c4.get().doCreate();
    }

    public boolean isParallaxProcess() {
        return c4.get().isParallaxProcess();
    }

    public boolean isInstalled(String packageName, int userId) {
        return c4.get().isInstalled(packageName, userId);
    }

    public InstallResult installPackageAsUser(String packageNameOrApkPath, int userId) {
        return fromSdk(c4.get().installPackageAsUser(packageNameOrApkPath, userId));
    }

    public InstallResult installPackageAsUser(File apkFile, int userId) {
        return fromSdk(c4.get().installPackageAsUser(apkFile, userId));
    }

    public InstallResult installBundleAsUser(File bundleFile, int userId) {
        return fromSdk(c4.get().installBundleAsUser(bundleFile, userId));
    }

    public boolean launchApk(String packageName, int userId) {
        return c4.get().launchApk(packageName, userId);
    }

    public void stopPackage(String packageName, int userId) {
        c4.get().stopPackage(packageName, userId);
    }

    public void uninstallPackageAsUser(String packageName, int userId) {
        c4.get().uninstallPackageAsUser(packageName, userId);
    }

    public List<PackageInfo> getInstalledPackages(int flags, int userId) {
        return c4.get().getInstalledPackages(flags, userId);
    }

    public void setTargetGameFps(int fps) {
        c4.get().setTargetGameFps(fps);
    }

    public void setInMemoryPluginUrl(String url, String expectedSha256) {
        c4.get().setInMemoryPluginUrl(url, expectedSha256);
    }

    public void setAutopilotGamingEngineEnabled(boolean enabled) {
        c4.get().setAutopilotGamingEngineEnabled(enabled);
    }

    public void setLowNetworkOptimizationEnabled(boolean enabled) {
        c4.get().setLowNetworkOptimizationEnabled(enabled);
    }

    public void setAudioLowLatencyEnabled(boolean enabled) {
        c4.get().setAudioLowLatencyEnabled(enabled);
    }

    public void setThermalGuardEnabled(boolean enabled) {
        c4.get().setThermalGuardEnabled(enabled);
    }

    public void setAnogsRetOffsets(String packageName, String buildId, String offsets) {
        c4.get().setAnogsRetOffsets(packageName, buildId, offsets);
    }

    private static InstallResult fromSdk(v3 result) {
        InstallResult out = new InstallResult();
        if (result == null) {
            out.success = false;
            out.msg = "SDK returned no install result";
            return out;
        }
        out.success = result.a;
        out.packageName = result.b;
        out.msg = result.c;
        return out;
    }
}
