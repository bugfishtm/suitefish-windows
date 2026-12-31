using System.Net;
using System.Text.RegularExpressions;

namespace suitefish.Core;

/// <summary>
/// Reads the version.php of a Suitefish module. The file is only read as text
/// and never executed: $x["name"] = "value"; and $x["name"] = "text".$x["other"];
/// </summary>
internal static partial class ModuleFile
{
    private const int MaxText = 20_000;
    private const string Quoted = @"(?:""(?:[^""\\]|\\.)*""|'(?:[^'\\]|\\.)*')";
    private const string Key = @"\$x\[\s*[""'](?<key>[^""'\]]+)[""']\s*\]";

    [GeneratedRegex(Key + @"\s*=\s*(?<text>" + Quoted + @")\s*(?:\.\s*\$x\[\s*[""'](?<other>[^""'\]]+)[""']\s*\]\s*)?;", RegexOptions.Singleline | RegexOptions.CultureInvariant, 2000)]
    private static partial Regex Assignment();

    [GeneratedRegex(@"\\(.)", RegexOptions.Singleline)]
    private static partial Regex Escape();

    [GeneratedRegex(@"<\s*li\b[^>]*>", RegexOptions.IgnoreCase)]
    private static partial Regex ListItem();

    [GeneratedRegex(@"<\s*(?:br|/p|/tr|/li|/ul|/ol|/div|/h[1-6])\b[^>]*>", RegexOptions.IgnoreCase)]
    private static partial Regex LineEnd();

    [GeneratedRegex(@"</?[a-z][^<>]*>", RegexOptions.IgnoreCase)]
    private static partial Regex Tag();

    /// <summary>All values of the file, or an empty list if it is missing or not readable.</summary>
    public static Dictionary<string, string> Read(string folder)
    {
        var values = new Dictionary<string, string>();
        try
        {
            var file = new FileInfo(Path.Combine(folder, "version.php"));
            if (!file.Exists || file.Length > 256 * 1024)
            {
                return values;
            }
            foreach (Match match in Assignment().Matches(File.ReadAllText(file.FullName)))
            {
                string other = match.Groups["other"].Success ? values.GetValueOrDefault(match.Groups["other"].Value, "") : "";
                values[match.Groups["key"].Value] = Unquote(match.Groups["text"].Value) + other;
            }
        }
        catch (Exception e) when (e is IOException or UnauthorizedAccessException or RegexMatchTimeoutException)
        {
        }
        return values;
    }

    /// <summary>
    /// Cuts a text that is far longer than any real one. Texts come from servers,
    /// and a huge one would keep the patterns below busy for minutes.
    /// </summary>
    public static string Shorten(string text) => text.Length > MaxText ? text[..MaxText] : text;

    /// <summary>Descriptions may contain simple HTML such as br and li. This makes plain text of it.</summary>
    public static string PlainText(string text)
    {
        text = Shorten(text);
        text = ListItem().Replace(text, "\n- ");
        text = LineEnd().Replace(text, "\n");
        text = WebUtility.HtmlDecode(Tag().Replace(text, ""));
        return string.Join("\n", text.Split('\n').Select(line => line.Trim())).Replace("\n\n\n", "\n\n").Trim();
    }

    private static string Unquote(string quoted)
    {
        string body = quoted[1..^1];
        return quoted[0] == '"'
            ? Escape().Replace(body, m => m.Groups[1].Value switch
            {
                "n" => "\n",
                "r" => "",
                "t" => " ",
                "\\" or "\"" or "$" => m.Groups[1].Value,
                _ => m.Value,
            })
            : Escape().Replace(body, m => m.Groups[1].Value is "\\" or "'" ? m.Groups[1].Value : m.Value);
    }
}
