using System.Text.RegularExpressions;

namespace suitefish.Core;

/// <summary>Compares version numbers such as 1.2, v1.2.0 or 1.2.0.4.</summary>
internal static partial class VersionNumber
{
    [GeneratedRegex(@"^\s*v?(\d{1,9}(?:\.\d{1,9}){0,3})(?!\d)", RegexOptions.IgnoreCase | RegexOptions.CultureInvariant)]
    private static partial Regex Number();

    /// <summary>The four numbers of a version. Missing ones are 0, so 1.2 and 1.2.0 are the same.</summary>
    public static bool TryParse(string? text, out Version version)
    {
        version = new Version(0, 0, 0, 0);
        Match match = Number().Match(text ?? "");
        if (!match.Success)
        {
            return false;
        }
        int[] parts = new int[4];
        string[] numbers = match.Groups[1].Value.Split('.');
        for (int i = 0; i < numbers.Length; i++)
        {
            parts[i] = int.Parse(numbers[i], System.Globalization.CultureInfo.InvariantCulture);
        }
        version = new Version(parts[0], parts[1], parts[2], parts[3]);
        return true;
    }

    /// <summary>True only if both are readable and the first one is higher.</summary>
    public static bool IsNewer(string? candidate, string? than) =>
        TryParse(candidate, out Version a) && TryParse(than, out Version b) && a > b;

    public static bool AreEqual(string? one, string? other) =>
        TryParse(one, out Version a) && TryParse(other, out Version b) && a == b;
}
