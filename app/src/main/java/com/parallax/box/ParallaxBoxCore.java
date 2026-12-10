package com.parallax.box;

import android.content.Context;
import android.content.pm.PackageInfo;

import com.parallax.box.entity.pm.InstallResult;
import f.b.f4;
import f.b.q;
import f.b.x3;

import java.io.File;
import java.util.List;

/**
 * Public compatibility facade for the fresh (hardened) ParallaxBox AAR.
 *
 * The shipped SDK repackages its internal core to f4 and keeps only the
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
        return f4.getContext();
    }

    public static void setEnableDaemonService(boolean enabled) {
        f4.setEnableDaemonService(enabled);
    }

    public void addAppLifecycleCallback(q callback) {
        f4.get().addAppLifecycleCallback(callback);
    }

    public void removeAppLifecycleCallback(q callback) {
        f4.get().removeAppLifecycleCallback(callback);
    }

    public static void setHideRoot(boolean enabled) {
        f4.setHideRoot(enabled);
    }

    public static void setHideXposed(boolean enabled) {
        f4.setHideXposed(enabled);
    }

    public static String getInMemoryPluginPayload() {
        return f4.getInMemoryPluginPayload();
    }

    public static String resetVirtualDeviceIdentity() {
        return f4.resetVirtualDeviceIdentity();
    }

    public static boolean loadCustomLibrary(String pathOrName) {
        return f.b.f4.loadCustomLibrary(pathOrName);
    }

    public boolean unlockLoaderLoginGate(String key) {
        return LoaderSessionGate.a5(getContext(), key);
    }

    public Thread.UncaughtExceptionHandler getExceptionHandler() {
        return f4.get().getExceptionHandler();
    }

    public void setExceptionHandler(Thread.UncaughtExceptionHandler handler) {
        f4.get().setExceptionHandler(handler);
    }

    public void ensureInitialized(Context context) {
        f4.get().ensureInitialized(context);
    }

    public void init(Context context) {
        f4.get().init(context);
    }

    public void doAttachBaseContext(Context context) {
        f4.get().doAttachBaseContext(context);
    }

    public void doCreate(Context context) {
        f4.get().doCreate(context);
    }

    public void doCreate() {
        f4.get().doCreate();
    }

    public boolean isParallaxProcess() {
        return f4.get().isParallaxProcess();
    }

    public boolean isInstalled(String packageName, int userId) {
        return f4.get().isInstalled(packageName, userId);
    }

    public InstallResult installPackageAsUser(String packageNameOrApkPath, int userId) {
        return fromSdk(f4.get().installPackageAsUser(packageNameOrApkPath, userId));
    }

    public InstallResult installPackageAsUser(File apkFile, int userId) {
        return fromSdk(f4.get().installPackageAsUser(apkFile, userId));
    }

    public InstallResult installBundleAsUser(File bundleFile, int userId) {
        return fromSdk(f4.get().installBundleAsUser(bundleFile, userId));
    }

    public boolean launchApk(String packageName, int userId) {
        return f4.get().launchApk(packageName, userId);
    }

    public void stopPackage(String packageName, int userId) {
        f4.get().stopPackage(packageName, userId);
    }

    public void uninstallPackageAsUser(String packageName, int userId) {
        f4.get().uninstallPackageAsUser(packageName, userId);
    }

    public List<PackageInfo> getInstalledPackages(int flags, int userId) {
        return f4.get().getInstalledPackages(flags, userId);
    }

    public void setTargetGameFps(int fps) {
        f4.get().setTargetGameFps(fps);
    }

    public void setInMemoryPluginUrl(String url, String expectedSha256) {
        f4.get().setInMemoryPluginUrl(url, expectedSha256);
    }

    public void setAutopilotGamingEngineEnabled(boolean enabled) {
        f4.get().setAutopilotGamingEngineEnabled(enabled);
    }

    public void setLowNetworkOptimizationEnabled(boolean enabled) {
        f4.get().setLowNetworkOptimizationEnabled(enabled);
    }

    public void setAudioLowLatencyEnabled(boolean enabled) {
        f4.get().setAudioLowLatencyEnabled(enabled);
    }

    public void setThermalGuardEnabled(boolean enabled) {
        f4.get().setThermalGuardEnabled(enabled);
    }

    public void setAnogsRetOffsets(String packageName, String buildId, String offsets) {
        f4.get().setAnogsRetOffsets(packageName, buildId, offsets);
    }

    private static InstallResult fromSdk(x3 result) {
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
