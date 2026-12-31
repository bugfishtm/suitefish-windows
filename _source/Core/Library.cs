using System.ComponentModel;
using System.Diagnostics;

namespace suitefish.Core;

/// <summary>An installed software: one folder in sf-apps.</summary>
internal sealed record InstalledApp(string Folder, string Ident, string Name, string Description, string Version, string Author, string License, string Executable)
{
    /// <summary>The preview picture of the module, or null.</summary>
    public string? Picture { get; init; }
}

/// <summary>Installs, updates, starts and deletes software in sf-apps.</summary>
internal static class Library
{
    /// <summary>User data. Updates never touch these folders.</summary>
    private static readonly string[] KeptFolders = ["__Output", "__Config", "__Persistent"];

    public static List<InstalledApp> Load()
    {
        Directory.CreateDirectory(AppInfo.Apps);
        var apps = new List<InstalledApp>();
        foreach (string folder in Directory.GetDirectories(AppInfo.Apps))
        {
            Dictionary<string, string> values = ModuleFile.Read(folder);
            string ident = values.GetValueOrDefault("rname", "").Trim();
            if (ident == "")
            {
                continue;
            }
            string Value(string key) => ModuleFile.PlainText(values.GetValueOrDefault(key, ""));
            string name = Value("name");
            apps.Add(new InstalledApp(folder, ident, name == "" ? ident : name, Value("description"), Value("version"),
                Value("author"), Value("license"), values.GetValueOrDefault("software_executable", "").Trim())
            {
                Picture = new[] { "preview.jpg", "preview.jpeg", "preview.png" }.Select(file => Path.Combine(folder, file)).FirstOrDefault(File.Exists),
            });
        }
        return [.. apps.OrderBy(app => app.Name, StringComparer.CurrentCultureIgnoreCase).ThenBy(app => app.Folder, StringComparer.Ordinal)];
    }

    public static async Task Install(StoreEntry entry, IProgress<Step> progress, CancellationToken cancel)
    {
        using var work = new WorkFolder();
        string module = await Fetch(entry, work, progress, cancel);
        progress.Report(new Step("op_move_start"));
        int number = 100000;
        while (FileTools.Exists(Path.Combine(AppInfo.Apps, number.ToString())))
        {
            number++;
        }
        Directory.CreateDirectory(AppInfo.Apps);
        await Task.Run(() => FileTools.Move(module, Path.Combine(AppInfo.Apps, number.ToString())), CancellationToken.None);
    }

    /// <summary>
    /// Replaces an installed software with the version from the store. User data
    /// stays: the folders in <see cref="KeptFolders"/>, and files next to the
    /// program that the new version does not bring itself. If anything fails, the
    /// old version is back in place.
    /// </summary>
    public static async Task Update(InstalledApp app, StoreEntry entry, IProgress<Step> progress, CancellationToken cancel)
    {
        using var work = new WorkFolder();
        string module = await Fetch(entry, work, progress, cancel);
        progress.Report(new Step("op_move_start"));
        await Task.Run(() =>
        {
            using var swap = new FileSwap();
            string next = swap.Prepare(module);
            string old = swap.SetAside(app.Folder); // fails if the software is running
            // The new version gets the user data first and its place last. So
            // nobody can start it while the data is still missing.
            foreach (string path in Directory.GetFileSystemEntries(old))
            {
                string name = Path.GetFileName(path);
                string target = Path.Combine(next, name);
                if (!Directory.Exists(path))
                {
                    if (!FileTools.Exists(target))
                    {
                        swap.Move(path, target);
                    }
                }
                else if (KeptFolders.Contains(name, StringComparer.OrdinalIgnoreCase))
                {
                    swap.Put(path, target);
                }
            }
            swap.Move(next, app.Folder);
            swap.Commit();
        }, CancellationToken.None);
    }

    public static Task Delete(InstalledApp app) => Task.Run(() =>
    {
        // Out of sf-apps first: that works completely, or not at all if the software is running.
        Directory.CreateDirectory(AppInfo.Cache);
        string trash = Path.Combine(AppInfo.Cache, "deleted-" + Guid.NewGuid().ToString("N"));
        FileTools.Move(app.Folder, trash);
        FileTools.TryDelete(trash);
    });

    public static void Start(InstalledApp app)
    {
        if (app.Executable == "")
        {
            throw new UserError("err_no_program");
        }
        // The program may be in a subfolder, but never outside the folder of the software.
        string? file = SafeName.Inside(app.Folder, app.Executable);
        if (file is null || !File.Exists(file))
        {
            file = SafeName.Inside(app.Folder, Path.GetFileName(app.Executable)); // like version 1.0
        }
        if (file is null || !File.Exists(file))
        {
            throw new UserError("err_no_program", Path.GetFileName(app.Executable));
        }
        try
        {
            using Process? _ = Process.Start(new ProcessStartInfo(file) { WorkingDirectory = Path.GetDirectoryName(file), UseShellExecute = true });
        }
        catch (Win32Exception e) when (e.NativeErrorCode == 1223)
        {
            // The user said no to the question of Windows for administrator rights.
        }
        catch (Win32Exception e)
        {
            throw new UserError("err_start", e.Message, e);
        }
    }

    public static void OpenFolder(InstalledApp app)
    {
        if (!Directory.Exists(app.Folder))
        {
            throw new UserError("err_start");
        }
        using Process? _ = Process.Start(new ProcessStartInfo(app.Folder) { UseShellExecute = true, Verb = "open" });
    }

    /// <summary>Downloads and unpacks a module. Returns its folder.</summary>
    private static async Task<string> Fetch(StoreEntry entry, WorkFolder work, IProgress<Step> progress, CancellationToken cancel)
    {
        string zip = work.File("package.zip");
        string files = work.File("files");
        await StoreClient.Download(entry.Package, zip, progress, cancel);
        await Task.Run(() => PackageArchive.Extract(zip, files, progress, cancel), cancel);
        // A module is one folder with the name of its identifier. Without a
        // version.php the software would never show up in the library.
        string module = Path.Combine(files, entry.Ident);
        if (!ModuleFile.Read(module).ContainsKey("rname"))
        {
            throw new UserError("err_package");
        }
        return module;
    }
}
