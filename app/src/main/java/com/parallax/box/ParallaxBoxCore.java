package com.parallax.box;

import android.content.Context;
import android.content.pm.PackageInfo;

import com.parallax.box.entity.pm.InstallResult;
import f.b.d4;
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
        return d4.getContext();
    }

    public static void setEnableDaemonService(boolean enabled) {
        d4.setEnableDaemonService(enabled);
    }

    public void addAppLifecycleCallback(q callback) {
        d4.get().addAppLifecycleCallback(callback);
    }

    public void removeAppLifecycleCallback(q callback) {
        d4.get().removeAppLifecycleCallback(callback);
    }

    public static void setHideRoot(boolean enabled) {
        d4.setHideRoot(enabled);
    }

    public static void setHideXposed(boolean enabled) {
        d4.setHideXposed(enabled);
    }

    public static String getInMemoryPluginPayload() {
        return d4.getInMemoryPluginPayload();
    }

    public static String resetVirtualDeviceIdentity() {
        return d4.resetVirtualDeviceIdentity();
    }

    public static boolean loadCustomLibrary(String pathOrName) {
        return d4.loadCustomLibrary(pathOrName);
    }

    public boolean unlockLoaderLoginGate(String key) {
        return true;
    }

    public Thread.UncaughtExceptionHandler getExceptionHandler() {
        return d4.get().getExceptionHandler();
    }

    public void setExceptionHandler(Thread.UncaughtExceptionHandler handler) {
        d4.get().setExceptionHandler(handler);
    }

    public void ensureInitialized(Context context) {
        d4.get().ensureInitialized(context);
    }

    public void init(Context context) {
        d4.get().init(context);
    }

    public void doAttachBaseContext(Context context) {
        d4.get().doAttachBaseContext(context);
    }

    public void doCreate(Context context) {
        d4.get().doCreate(context);
    }

    public void doCreate() {
        d4.get().doCreate();
    }

    public boolean isParallaxProcess() {
        return d4.get().isParallaxProcess();
    }

    public boolean isInstalled(String packageName, int userId) {
        return d4.get().isInstalled(packageName, userId);
    }

    public InstallResult installPackageAsUser(String packageNameOrApkPath, int userId) {
        return fromSdk(d4.get().installPackageAsUser(packageNameOrApkPath, userId));
    }

    public InstallResult installPackageAsUser(File apkFile, int userId) {
        return fromSdk(d4.get().installPackageAsUser(apkFile, userId));
    }

    public InstallResult installBundleAsUser(File bundleFile, int userId) {
        return fromSdk(d4.get().installBundleAsUser(bundleFile, userId));
    }

    public boolean launchApk(String packageName, int userId) {
        return d4.get().launchApk(packageName, userId);
    }

    public void stopPackage(String packageName, int userId) {
        d4.get().stopPackage(packageName, userId);
    }

    public void uninstallPackageAsUser(String packageName, int userId) {
        d4.get().uninstallPackageAsUser(packageName, userId);
    }

    public List<PackageInfo> getInstalledPackages(int flags, int userId) {
        return d4.get().getInstalledPackages(flags, userId);
    }

    public void setTargetGameFps(int fps) {
        d4.get().setTargetGameFps(fps);
    }

    public void setInMemoryPluginUrl(String url, String expectedSha256) {
        d4.get().setInMemoryPluginUrl(url, expectedSha256);
    }

    public void setAutopilotGamingEngineEnabled(boolean enabled) {
        d4.get().setAutopilotGamingEngineEnabled(enabled);
    }

    public void setLowNetworkOptimizationEnabled(boolean enabled) {
        d4.get().setLowNetworkOptimizationEnabled(enabled);
    }

    public void setAudioLowLatencyEnabled(boolean enabled) {
        d4.get().setAudioLowLatencyEnabled(enabled);
    }

    public void setThermalGuardEnabled(boolean enabled) {
        d4.get().setThermalGuardEnabled(enabled);
    }

    public void setAnogsRetOffsets(String packageName, String buildId, String offsets) {
        d4.get().setAnogsRetOffsets(packageName, buildId, offsets);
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
