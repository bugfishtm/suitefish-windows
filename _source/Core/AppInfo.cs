namespace suitefish.Core;

/// <summary>Fixed facts about this program and where it keeps its files.</summary>
internal static class AppInfo
{
    public const string DefaultServer = "https://store.suitefish.com";
    public const string Website = "https://suitefish.com";
    public const string GitHub = "https://github.com/bugfishtm/suitefish-windows";
    public const string Documentation = "https://bugfishtm.github.io/suitefish-cms/";
    public const string Releases = GitHub + "/releases";
    public const string Developer = "https://bugfish.eu";
    public const string DeveloperGitHub = "https://github.com/bugfishtm";
    public const string Discord = "https://discord.com/invite/xCj7AEMmye";
    public const string Donate = "https://bugfish.eu/donate";

    /// <summary>Version of the running program, as set in suitefish.csproj.</summary>
    public static readonly string Version = typeof(AppInfo).Assembly.GetName().Version!.ToString(3);

    /// <summary>
    /// The folder of the program. Everything is stored next to it, so that the
    /// whole folder can be moved. Never use the current directory instead: it
    /// depends on how the program was started.
    /// </summary>
    public static readonly string Root = Path.TrimEndingDirectorySeparator(AppContext.BaseDirectory);

    /// <summary>Installed software, one numbered folder each.</summary>
    public static readonly string Apps = Path.Combine(Root, "sf-apps");

    /// <summary>Downloads and unpacked files. Emptied at every start.</summary>
    public static readonly string Cache = Path.Combine(Root, "sf-cache");

    public static readonly string Database = Path.Combine(Root, "settings.db");
    public static readonly string Program = Path.Combine(Root, "suitefish.exe");
}

/// <summary>
/// An error that is shown to the user. The message is a key of the language
/// files; the detail is technical and stays as it is.
/// </summary>
internal sealed class UserError(string key, string detail = "", Exception? inner = null) : Exception(key, inner)
{
    public string Key { get; } = key;
    public string Detail { get; } = detail;

    public string Text => Lang.Text(Key) + (Detail == "" ? "" : " (" + Detail + ")");
}
