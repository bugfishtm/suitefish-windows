using System.ComponentModel;
using System.Globalization;
using System.Text.Json;
using System.Windows.Data;
using System.Windows.Markup;

namespace suitefish.Core;

/// <summary>A language as shown in the settings.</summary>
internal sealed record LangName(string Code, string Name)
{
    public override string ToString() => Name;
}

/// <summary>
/// Texts of the user interface. One JSON file per language in the folder
/// "Languages"; a text that is missing there is shown in English.
/// </summary>
internal sealed class Lang : INotifyPropertyChanged
{
    /// <summary>Codes as in settings.db and on the server. Note "in" for Hindi and "kr" for Korean.</summary>
    public static readonly IReadOnlyList<LangName> All =
    [
        new("de", "Deutsch"), new("en", "English"), new("es", "Español"), new("fr", "Français"),
        new("in", "हिन्दी"), new("it", "Italiano"), new("ja", "日本語"), new("kr", "한국어"),
        new("pt", "Português"), new("ru", "Русский"), new("tr", "Türkçe"), new("zh", "中文"),
    ];

    public static readonly Lang Current = new();

    private readonly Dictionary<string, string> english = Load("en");
    private Dictionary<string, string> texts;

    public event PropertyChangedEventHandler? PropertyChanged;

    private Lang() => texts = english;

    public string Code { get; private set; } = "en";

    public string this[string key] => texts.GetValueOrDefault(key) ?? english.GetValueOrDefault(key) ?? key;

    public void Use(string code)
    {
        Code = All.Any(l => l.Code == code) ? code : "en";
        texts = Load(Code);
        PropertyChanged?.Invoke(this, new PropertyChangedEventArgs(Binding.IndexerName));
    }

    public static string Text(string key) => Current[key];

    /// <summary>A text with {0} in it.</summary>
    public static string Text(string key, string value) => Current[key].Replace("{0}", value);

    /// <summary>The language of Windows, if Suitefish has it.</summary>
    public static string OfWindows()
    {
        string code = CultureInfo.CurrentUICulture.TwoLetterISOLanguageName;
        code = code switch { "hi" => "in", "ko" => "kr", _ => code };
        return All.Any(l => l.Code == code) ? code : "en";
    }

    public static string Size(long bytes)
    {
        string[] units = ["B", "KB", "MB", "GB", "TB"];
        double size = bytes;
        int unit = 0;
        while (size >= 1024 && unit < units.Length - 1)
        {
            size /= 1024;
            unit++;
        }
        return size.ToString(unit > 1 ? "0.#" : "0", CultureInfo.CurrentCulture) + " " + units[unit];
    }

    private static Dictionary<string, string> Load(string code)
    {
        using Stream file = typeof(Lang).Assembly.GetManifestResourceStream("Languages." + code + ".json")!;
        return JsonSerializer.Deserialize<Dictionary<string, string>>(file)!;
    }
}

/// <summary>{c:Tr key} in XAML: a text that follows the language setting.</summary>
[MarkupExtensionReturnType(typeof(string))]
internal sealed class TrExtension(string key) : MarkupExtension
{
    public override object ProvideValue(IServiceProvider services) =>
        new Binding("[" + key + "]") { Source = Lang.Current, Mode = BindingMode.OneWay }.ProvideValue(services);
}
