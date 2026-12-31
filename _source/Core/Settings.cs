using Microsoft.Data.Sqlite;

namespace suitefish.Core;

/// <summary>
/// The settings in settings.db. Table and names are the same as in version 1.0,
/// so both directions of an update keep the settings.
/// </summary>
internal sealed class Settings
{
    private readonly Dictionary<string, string> values = [];

    public Settings()
    {
        try
        {
            Load();
        }
        catch (SqliteException e) when (e.SqliteErrorCode is 11 or 26) // damaged, or not a database
        {
            File.Move(AppInfo.Database, AppInfo.Database + ".damaged", overwrite: true);
            Load();
        }
    }

    public string StoreServer => ServerAddress.Parse(Get("setting_server_store")) ?? AppInfo.DefaultServer;
    public string UpdateServer => ServerAddress.Parse(Get("setting_server_update")) ?? AppInfo.DefaultServer;
    public bool CloseToTray => Get("setting_use_tray_on_exit") == "1";
    public bool AutoUpdate => Get("setting_auto_update") == "1";
    public string LanguageCode => Get("setting_language") ?? Lang.OfWindows();

    public void Save(string storeServer, string updateServer, bool closeToTray, bool autoUpdate, string language)
    {
        using SqliteConnection db = Open(AppInfo.Database);
        using SqliteTransaction all = db.BeginTransaction();
        foreach (var (name, value) in new[]
        {
            ("setting_server_store", storeServer),
            ("setting_server_update", updateServer),
            ("setting_use_tray_on_exit", closeToTray ? "1" : "0"),
            ("setting_auto_update", autoUpdate ? "1" : "0"),
            ("setting_language", language),
        })
        {
            using SqliteCommand command = db.CreateCommand();
            command.Transaction = all;
            command.CommandText = "INSERT OR REPLACE INTO Settings (Shortcode, Value) VALUES (@name, @value)";
            command.Parameters.AddWithValue("@name", name);
            command.Parameters.AddWithValue("@value", value);
            command.ExecuteNonQuery();
            values[name] = value;
        }
        all.Commit();
    }

    /// <summary>Does the database engine of this PC work? Part of the self-check.</summary>
    public static void CheckEngine()
    {
        using SqliteConnection db = Open(":memory:");
        using SqliteCommand command = db.CreateCommand();
        command.CommandText = "SELECT sqlite_version()";
        command.ExecuteScalar();
    }

    private string? Get(string name) => values.GetValueOrDefault(name);

    private void Load()
    {
        using SqliteConnection db = Open(AppInfo.Database);
        using SqliteCommand create = db.CreateCommand();
        create.CommandText = "CREATE TABLE IF NOT EXISTS Settings (Id INTEGER PRIMARY KEY AUTOINCREMENT, Value TEXT NOT NULL, Shortcode TEXT NOT NULL UNIQUE)";
        create.ExecuteNonQuery();
        using SqliteCommand read = db.CreateCommand();
        read.CommandText = "SELECT Shortcode, Value FROM Settings";
        using SqliteDataReader row = read.ExecuteReader();
        while (row.Read())
        {
            values[row.GetString(0)] = row.GetString(1);
        }
    }

    private static SqliteConnection Open(string file)
    {
        SQLitePCL.Batteries_V2.Init();
        // Without pooling the file is closed at once, so the program folder can be moved.
        var db = new SqliteConnection(new SqliteConnectionStringBuilder { DataSource = file, Pooling = false }.ToString());
        db.Open();
        return db;
    }
}

/// <summary>Addresses of store and update servers.</summary>
internal static class ServerAddress
{
    /// <summary>
    /// The address without a slash at the end, or null if it is not usable.
    /// Without http:// or https:// in front, https is meant.
    /// </summary>
    public static string? Parse(string? text)
    {
        text = (text ?? "").Trim();
        if (text == "")
        {
            return null;
        }
        if (!text.Contains("://"))
        {
            text = "https://" + text;
        }
        return Uri.TryCreate(text, UriKind.Absolute, out Uri? uri)
            && (uri.Scheme == Uri.UriSchemeHttps || uri.Scheme == Uri.UriSchemeHttp)
            && uri.Host != "" && uri.UserInfo == "" && uri.Query == "" && uri.Fragment == ""
            ? uri.GetLeftPart(UriPartial.Path).TrimEnd('/')
            : null;
    }

    /// <summary>Can nobody on the way change what this address delivers?</summary>
    public static bool IsProtected(string address) =>
        Uri.TryCreate(address, UriKind.Absolute, out Uri? uri) && (uri.Scheme == Uri.UriSchemeHttps || uri.IsLoopback);
}
