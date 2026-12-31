using System.Diagnostics;

namespace suitefish.Core;

/// <summary>
/// Updates Suitefish itself.
///
/// The new version is downloaded, checked and started once for a self-check
/// before any file is replaced. A running program cannot be overwritten on
/// Windows, but its files can be renamed. So the old files are moved to the
/// cache, the new ones take their place, and Suitefish starts again.
/// </summary>
internal static class SelfUpdate
{
    /// <summary>Starts the program only to see if it works. Every later version must keep this.</summary>
    public const string SelfCheckArgument = "--self-check";

    /// <summary>Tells the new version that it was started by an update.</summary>
    public const string UpdatedArgument = "--updated";

    /// <summary>
    /// Can this release be installed automatically? It replaces the program that
    /// checks everything else, so https and a checksum are required here.
    /// </summary>
    public static bool IsPossible(ClientRelease release, string server) =>
        release.Package is { Sha256: not "" } package
        && ServerAddress.IsProtected(server)
        && ServerAddress.IsProtected(package.Address.AbsoluteUri);

    /// <summary>Installs the release and starts it. The caller must close this program afterwards.</summary>
    public static async Task Install(ClientRelease release, IProgress<Step> progress, CancellationToken cancel)
    {
        using var work = new WorkFolder();
        string zip = work.File("package.zip");
        string files = work.File("files");
        await StoreClient.Download(release.Package!, zip, progress, cancel);
        await Task.Run(() => PackageArchive.Extract(zip, files, progress, cancel), cancel);

        progress.Report(new Step("op_check"));
        string source = FindProgram(files);
        FileVersionInfo info = FileVersionInfo.GetVersionInfo(Path.Combine(source, "suitefish.dll"));
        // If the versions did not match, the new program would offer the same update again and again.
        if (info.ProductName != "Suitefish" || !VersionNumber.AreEqual(info.FileVersion, release.Version)
            || !VersionNumber.IsNewer(info.FileVersion, AppInfo.Version))
        {
            throw new UserError("err_client_version", info.FileVersion ?? "");
        }
        await SelfCheck(Path.Combine(source, "suitefish.exe"), cancel);

        progress.Report(new Step("op_move_start"));
        await Task.Run(() =>
        {
            using var swap = new FileSwap();
            // The files that Suitefish needs to start come last. If the PC loses power before
            // that, the old version still starts and puts everything back.
            foreach (string file in Directory.GetFiles(source, "*", SearchOption.AllDirectories)
                .OrderBy(file => Path.GetFileName(file).StartsWith("suitefish.", StringComparison.OrdinalIgnoreCase)))
            {
                string relative = Path.GetRelativePath(source, file);
                if (!IsUserData(relative))
                {
                    swap.Put(file, Path.Combine(AppInfo.Root, relative));
                }
            }
            // If this fails, everything is moved back.
            using Process? started = Process.Start(new ProcessStartInfo(AppInfo.Program, UpdatedArgument) { WorkingDirectory = AppInfo.Root, UseShellExecute = false });
            swap.Commit();
        }, CancellationToken.None);
    }

    /// <summary>The folder with the program: the package itself, or the only folder in it.</summary>
    private static string FindProgram(string files)
    {
        foreach (string folder in Directory.GetDirectories(files).Prepend(files))
        {
            if (File.Exists(Path.Combine(folder, "suitefish.exe")) && File.Exists(Path.Combine(folder, "suitefish.dll")))
            {
                return folder;
            }
        }
        throw new UserError("err_package");
    }

    /// <summary>
    /// Does the new version start on this PC? It would not if it needs a newer .NET
    /// than the one installed here, and then nobody could open Suitefish any more.
    /// </summary>
    private static async Task SelfCheck(string program, CancellationToken cancel)
    {
        var start = new ProcessStartInfo(program, SelfCheckArgument) { WorkingDirectory = Path.GetDirectoryName(program), UseShellExecute = false };
        start.Environment["DOTNET_DISABLE_GUI_ERRORS"] = "1"; // no message box of .NET
        using var limit = CancellationTokenSource.CreateLinkedTokenSource(cancel);
        limit.CancelAfter(TimeSpan.FromSeconds(60));
        try
        {
            using Process process = Process.Start(start)!;
            try
            {
                await process.WaitForExitAsync(limit.Token);
            }
            catch (OperationCanceledException)
            {
                process.Kill();
                throw;
            }
            if (process.ExitCode != 0)
            {
                throw new UserError("err_self_check", "code " + process.ExitCode);
            }
        }
        catch (Exception e) when (e is System.ComponentModel.Win32Exception || (e is OperationCanceledException && !cancel.IsCancellationRequested))
        {
            throw new UserError("err_self_check", "", e);
        }
    }

    private static bool IsUserData(string relative)
    {
        string top = relative.Split(Path.DirectorySeparatorChar)[0].ToLowerInvariant();
        return top is "sf-apps" or "sf-cache" || top.StartsWith("settings.db", StringComparison.Ordinal);
    }
}
