using System.Windows;
using System.Windows.Controls;
using suitefish.Core;

namespace suitefish.Views;

internal sealed partial class SettingsView : UserControl
{
    private Settings settings = null!;

    public event Action? Saved;
    public event Action<UserError>? Failed;

    public SettingsView()
    {
        InitializeComponent();
        LanguageBox.ItemsSource = Lang.All;
    }

    /// <summary>Shows the saved settings. Changes that were not saved are dropped.</summary>
    public void Show(Settings current)
    {
        settings = current;
        Fill(settings.StoreServer, settings.UpdateServer, settings.CloseToTray, settings.AutoUpdate, Lang.Current.Code);
    }

    private void Fill(string store, string update, bool tray, bool autoUpdate, string language)
    {
        StoreBox.Text = store;
        UpdateBox.Text = update;
        TrayBox.IsChecked = tray;
        AutoUpdateBox.IsChecked = autoUpdate;
        LanguageBox.SelectedValue = language;
    }

    private void Address_Changed(object sender, TextChangedEventArgs e)
    {
        string? store = ServerAddress.Parse(StoreBox.Text);
        string? update = ServerAddress.Parse(UpdateBox.Text);
        string note = store is null || update is null ? Lang.Text("err_address")
            : !ServerAddress.IsProtected(store) || !ServerAddress.IsProtected(update) ? Lang.Text("insecure_server")
            : "";
        AddressNote.Text = note;
        AddressNote.Visibility = note == "" ? Visibility.Collapsed : Visibility.Visible;
    }

    private void Save_Click(object sender, RoutedEventArgs e)
    {
        string? store = ServerAddress.Parse(StoreBox.Text);
        string? update = ServerAddress.Parse(UpdateBox.Text);
        if (store is null || update is null)
        {
            Failed?.Invoke(new UserError("err_address"));
            (store is null ? StoreBox : UpdateBox).Focus();
            return;
        }
        try
        {
            settings.Save(store, update, TrayBox.IsChecked == true, AutoUpdateBox.IsChecked == true, (string)LanguageBox.SelectedValue);
        }
        catch (Microsoft.Data.Sqlite.SqliteException error)
        {
            Failed?.Invoke(new UserError("err_files", error.Message));
            return;
        }
        Lang.Current.Use(settings.LanguageCode);
        Show(settings);
        Saved?.Invoke();
    }

    private void Revert_Click(object sender, RoutedEventArgs e) => Show(settings);

    private void Defaults_Click(object sender, RoutedEventArgs e) =>
        Fill(AppInfo.DefaultServer, AppInfo.DefaultServer, false, false, Lang.OfWindows());
}
