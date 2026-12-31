using System.Text.RegularExpressions;

namespace suitefish.Core;

/// <summary>Checks names that come from a server or a package before they become part of a path.</summary>
internal static partial class SafeName
{
    [GeneratedRegex(@"^(con|prn|aux|nul|conin\$|conout\$|com[0-9¹²³]|lpt[0-9¹²³])\s*(\..*)?$", RegexOptions.IgnoreCase | RegexOptions.CultureInvariant)]
    private static partial Regex Device();

    /// <summary>Can this be the name of one file or folder, and nothing else?</summary>
    public static bool IsValid(string name) =>
        name.Length is > 0 and <= 255
        && name.IndexOfAny(Path.GetInvalidFileNameChars()) < 0
        && !name.EndsWith('.') && !name.EndsWith(' ') // Windows drops these, so "..  " would become ".."
        && !Device().IsMatch(name);

    /// <summary>
    /// The full path of a relative path from a package, or null if it is not
    /// allowed. The result is always inside <paramref name="folder"/>.
    /// </summary>
    public static string? Inside(string folder, string relative)
    {
        string[] parts = relative.Replace('\\', '/').Split('/', StringSplitOptions.RemoveEmptyEntries);
        if (relative.StartsWith('/') || relative.StartsWith('\\') || parts.Length == 0 || !parts.All(IsValid))
        {
            return null;
        }
        string root = Path.GetFullPath(folder) + Path.DirectorySeparatorChar;
        string full = Path.GetFullPath(Path.Combine([folder, .. parts]));
        return full.StartsWith(root, StringComparison.OrdinalIgnoreCase) ? full : null;
    }
}
