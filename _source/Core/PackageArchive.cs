using System.IO.Compression;

namespace suitefish.Core;

/// <summary>Unpacks downloaded ZIP files.</summary>
internal static class PackageArchive
{
    private const int MaxEntries = 200_000;

    /// <summary>
    /// Unpacks into a new folder. Refuses the whole package if a single name in it
    /// would leave that folder or cannot exist on Windows.
    /// </summary>
    public static void Extract(string zip, string folder, IProgress<Step> progress, CancellationToken cancel)
    {
        progress.Report(new Step("op_extract_start", 0));
        Directory.CreateDirectory(folder);
        try
        {
            using ZipArchive archive = ZipFile.OpenRead(zip);
            if (archive.Entries.Count > MaxEntries)
            {
                throw new UserError("err_package");
            }
            var targets = new List<(ZipArchiveEntry Entry, string Path)>();
            long total = 0;
            foreach (ZipArchiveEntry entry in archive.Entries)
            {
                string name = entry.FullName.Replace('\\', '/');
                while (name.StartsWith("./", StringComparison.Ordinal))
                {
                    name = name[2..];
                }
                if (name == "")
                {
                    continue;
                }
                targets.Add((entry, SafeName.Inside(folder, name) ?? throw new UserError("err_unsafe", Shorten(name))));
                total = checked(total + entry.Length);
                if (entry.IsEncrypted)
                {
                    throw new UserError("err_package");
                }
            }
            FileTools.RequireSpace(total);

            long done = 0;
            int shown = 0;
            byte[] buffer = new byte[128 * 1024];
            foreach ((ZipArchiveEntry entry, string path) in targets)
            {
                cancel.ThrowIfCancellationRequested();
                if (entry.FullName.EndsWith('/') || entry.FullName.EndsWith('\\'))
                {
                    Directory.CreateDirectory(path); // empty folders such as __Config count, too
                    continue;
                }
                Directory.CreateDirectory(Path.GetDirectoryName(path)!);
                using Stream from = entry.Open();
                using var to = new FileStream(path, FileMode.CreateNew, FileAccess.Write, FileShare.None);
                long left = entry.Length;
                int count;
                while ((count = from.Read(buffer, 0, buffer.Length)) > 0)
                {
                    cancel.ThrowIfCancellationRequested();
                    left -= count;
                    if (left < 0)
                    {
                        throw new UserError("err_package"); // contains more than it says
                    }
                    to.Write(buffer, 0, count);
                    done += count;
                    int percent = total > 0 ? (int)(done * 100 / total) : 100;
                    if (percent != shown)
                    {
                        shown = percent;
                        progress.Report(new Step("op_extract_start", percent / 100.0));
                    }
                }
                if (left != 0)
                {
                    throw new UserError("err_package");
                }
            }
        }
        catch (Exception e) when (e is InvalidDataException or NotSupportedException or OverflowException)
        {
            throw new UserError("err_package", "ZIP", e);
        }
        catch (Exception e) when (e is IOException or UnauthorizedAccessException)
        {
            throw new UserError("err_files", e.Message, e);
        }
    }

    private static string Shorten(string name) => name.Length > 80 ? name[..80] + "..." : name;
}
