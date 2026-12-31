namespace suitefish.Core;

/// <summary>File operations that cope with read-only files and with virus scanners that are still looking.</summary>
internal static class FileTools
{
    public static bool Exists(string path) => File.Exists(path) || Directory.Exists(path);

    /// <summary>
    /// Moves a file or folder within the program folder. This is a rename, so it
    /// either happens completely or not at all. A folder cannot be renamed while
    /// something inside it is in use.
    /// </summary>
    public static void Move(string from, string to)
    {
        try
        {
            Retry(() => Directory.Move(from, to)); // moves files as well
        }
        catch (Exception e) when (e is IOException or UnauthorizedAccessException)
        {
            throw new UserError("files_in_use_product", Path.GetFileName(from), e);
        }
    }

    /// <summary>Deletes a file or folder. Links are removed, but never followed.</summary>
    public static void Delete(string path)
    {
        FileAttributes attributes;
        try
        {
            attributes = File.GetAttributes(path);
        }
        catch (Exception e) when (e is FileNotFoundException or DirectoryNotFoundException)
        {
            return;
        }
        bool isFolder = attributes.HasFlag(FileAttributes.Directory);
        bool isLink = attributes.HasFlag(FileAttributes.ReparsePoint);
        if (isFolder && !isLink)
        {
            foreach (string entry in Directory.GetFileSystemEntries(path))
            {
                Delete(entry);
            }
        }
        if (attributes.HasFlag(FileAttributes.ReadOnly) && !isLink)
        {
            File.SetAttributes(path, isFolder ? FileAttributes.Directory : FileAttributes.Normal);
        }
        Retry(() =>
        {
            if (isFolder) { Directory.Delete(path); } else { File.Delete(path); }
        });
    }

    /// <summary>For leftovers: what cannot be deleted now is deleted at the next start.</summary>
    public static void TryDelete(string path)
    {
        try
        {
            Delete(path);
        }
        catch (Exception e) when (e is IOException or UnauthorizedAccessException)
        {
        }
    }

    /// <summary>Is there room for this many bytes, plus a reserve?</summary>
    public static void RequireSpace(long bytes)
    {
        const long reserve = 100L << 20;
        long free;
        try
        {
            free = new DriveInfo(Path.GetPathRoot(AppInfo.Root)!).AvailableFreeSpace;
        }
        catch (Exception e) when (e is ArgumentException or IOException or UnauthorizedAccessException)
        {
            return; // network folders have no drive letter to ask
        }
        if (bytes > free - reserve)
        {
            throw new UserError("err_space", Lang.Size(bytes));
        }
    }

    private static void Retry(Action work)
    {
        for (int attempt = 1; ; attempt++)
        {
            try
            {
                work();
                return;
            }
            catch (Exception e) when (attempt < 10 && (e is IOException or UnauthorizedAccessException)
                && e is not (FileNotFoundException or DirectoryNotFoundException or PathTooLongException))
            {
                Thread.Sleep(150);
            }
        }
    }
}

/// <summary>A folder in the cache for one download. Deleted when the work is done.</summary>
internal sealed class WorkFolder : IDisposable
{
    public string Path { get; } = System.IO.Path.Combine(AppInfo.Cache, "work-" + Guid.NewGuid().ToString("N"));

    public WorkFolder() => Directory.CreateDirectory(Path);

    public string File(string name) => System.IO.Path.Combine(Path, name);

    public void Dispose() => FileTools.TryDelete(Path);
}
