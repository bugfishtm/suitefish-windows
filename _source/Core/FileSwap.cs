using System.Text;

namespace suitefish.Core;

/// <summary>
/// Moves files and folders into place in a way that can be undone. Used for
/// updates of installed software and of Suitefish itself.
///
/// Every move is written to a journal first. If something fails, all moves are
/// reversed at once. If the PC loses power in between, the next start of
/// Suitefish reverses them (<see cref="CleanCache"/>). Only if that happens in
/// the moment in which Suitefish replaces its own main files, it may not start
/// any more. Then the files of a release have to be copied over it by hand.
/// </summary>
internal sealed class FileSwap : IDisposable
{
    private const string Prefix = "swap-";
    private const string JournalName = "journal.txt";

    private readonly string home = Path.Combine(AppInfo.Cache, Prefix + Guid.NewGuid().ToString("N"));
    private int asides;
    private bool committed;

    public FileSwap() => Directory.CreateDirectory(home);

    public void Move(string from, string to)
    {
        Directory.CreateDirectory(Path.GetDirectoryName(to)!);
        // Relative paths, so that the journal is still right if the program folder was moved.
        string line = Path.GetRelativePath(AppInfo.Root, from) + "\t" + Path.GetRelativePath(AppInfo.Root, to) + "\n";
        using (var journal = new FileStream(Path.Combine(home, JournalName), FileMode.Append, FileAccess.Write, FileShare.Read, 4096, FileOptions.WriteThrough))
        {
            journal.Write(Encoding.UTF8.GetBytes(line));
        }
        FileTools.Move(from, to);
    }

    /// <summary>Takes something out of the way and returns where it is now.</summary>
    public string SetAside(string path)
    {
        string to = Path.Combine(home, "old-" + asides++);
        Move(path, to);
        return to;
    }

    /// <summary>
    /// Takes something new in and returns where it is now, so that it can be
    /// completed before it is moved to its place. Not in the journal: if the
    /// moves are reversed, it is deleted together with this folder.
    /// </summary>
    public string Prepare(string path)
    {
        string to = Path.Combine(home, "new");
        FileTools.Move(path, to);
        return to;
    }

    /// <summary>Moves something to a place that may be taken.</summary>
    public void Put(string from, string to)
    {
        if (FileTools.Exists(to))
        {
            SetAside(to);
        }
        Move(from, to);
    }

    /// <summary>Everything worked: the replaced files are not needed any more.</summary>
    public void Commit()
    {
        File.Delete(Path.Combine(home, JournalName));
        committed = true;
        FileTools.TryDelete(home);
    }

    public void Dispose()
    {
        if (!committed && Undo(home))
        {
            FileTools.TryDelete(home);
        }
    }

    /// <summary>
    /// Empties the cache at the start. Only what is needed to repair an
    /// interrupted update is kept until the repair has worked.
    /// </summary>
    public static void CleanCache()
    {
        Directory.CreateDirectory(AppInfo.Cache);
        foreach (string entry in Directory.GetFileSystemEntries(AppInfo.Cache))
        {
            if (!Path.GetFileName(entry).StartsWith(Prefix, StringComparison.Ordinal) || Undo(entry))
            {
                FileTools.TryDelete(entry);
            }
        }
    }

    /// <summary>Reverses the moves in a journal. Returns false if some of it must be tried again later.</summary>
    private static bool Undo(string home)
    {
        string journal = Path.Combine(home, JournalName);
        if (!File.Exists(journal))
        {
            return true;
        }
        bool complete = true;
        foreach (string line in File.ReadAllLines(journal).Reverse())
        {
            string[] paths = line.Split('\t');
            if (paths.Length != 2)
            {
                continue; // cut off while writing, so this move never started
            }
            string from = Path.Combine(AppInfo.Root, paths[0]);
            string to = Path.Combine(AppInfo.Root, paths[1]);
            if (FileTools.Exists(from) || !FileTools.Exists(to))
            {
                continue; // did not happen, or is reversed already
            }
            try
            {
                Directory.CreateDirectory(Path.GetDirectoryName(from)!);
                FileTools.Move(to, from);
            }
            catch (Exception e) when (e is UserError or IOException or UnauthorizedAccessException)
            {
                complete = false;
            }
        }
        return complete;
    }
}
