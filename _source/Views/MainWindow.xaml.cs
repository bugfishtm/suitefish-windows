using System.ComponentModel;
using System.Diagnostics;
using System.Windows;
using System.Windows.Automation;
using System.Windows.Controls;
using System.Windows.Input;
using System.Windows.Media;
using System.Windows.Threading;
using suitefish.Core;

namespace suitefish.Views;

/// <summary>The window: connects the pages with the store, the library and the updates.</summary>
internal sealed partial class MainWindow : Window
{
    private readonly Settings settings;
    private readonly Tray tray;
    private readonly DispatcherTimer updateTimer = new() { Interval = TimeSpan.FromHours(6) };
    private readonly DispatcherTimer messageTimer = new() { Interval = TimeSpan.FromSeconds(7) };

    private List<StoreEntry> catalog = [];
    private List<InstalledApp> installed = [];
    private CancellationTokenSource loading = new();
    private CancellationTokenSource? checking;
    private CancellationTokenSource? task;
    private bool catalogLoading;
    private UserError? catalogError;

    private ClientRelease? release;
    private string releaseServer = "";
    private UserError? releaseError;
    private string dismissedVersion = "";

    private TaskCompletionSource<bool>? question;
    private IInputElement? focusBefore;
    private bool exiting;

    public MainWindow(Settings settings)
    {
        this.settings = settings;
        InitializeComponent();
        tray = new Tray(ShowAgain, Quit);

        Store.RefreshRequested += () => Go(Refresh());
        Store.InstallRequested += item => Go(InstallOrUpdate(item));
        Store.DetailsRequested += item => Go(ShowDetails(item));
        LibraryPage.RefreshRequested += () => Go(Refresh());
        LibraryPage.StoreRequested += () => NavStore.IsChecked = true;
        LibraryPage.StartRequested += item => Try(() => Library.Start(item.App));
        LibraryPage.FolderRequested += item => Try(() => Library.OpenFolder(item.App));
        LibraryPage.UpdateRequested += item => Go(Update([item]));
        LibraryPage.UpdateAllRequested += () => Go(Update([.. LibraryItems().Where(item => item.HasUpdate)]));
        LibraryPage.DeleteRequested += item => Go(Delete(item));
        LibraryPage.DetailsRequested += item => Go(ShowDetails(item));
        SettingsPage.Saved += SettingsSaved;
        SettingsPage.Failed += error => ShowMessage(error.Text, MessageKind.Error);
        About.CheckRequested += () => Go(CheckForUpdate(byUser: true));
        About.LinkRequested += OpenLink;

        updateTimer.Tick += (_, _) => Go(CheckForUpdate(byUser: false));
        messageTimer.Tick += (_, _) => HideMessage();
        StateChanged += (_, _) => MaximizeButton.Content = WindowState == WindowState.Maximized ? "\uE923" : "\uE922";
        PreviewKeyDown += Window_KeyDown;
    }

    /// <summary>First steps after the window is there.</summary>
    public async Task Begin(bool updated)
    {
        ReloadLibrary();
        (installed.Count > 0 ? NavLibrary : NavStore).IsChecked = true;
        if (updated)
        {
            ShowMessage(Lang.Text("client_updated", AppInfo.Version), MessageKind.Ok);
        }
        updateTimer.Start();
        Task catalogTask = LoadCatalog();
        await CheckForUpdate(byUser: false);
        if (settings.AutoUpdate && !updated && CanUpdateItself && TaskState.Current.Idle && question is null)
        {
            await UpdateItself();
        }
        await catalogTask;
    }

    public void ShowAgain()
    {
        Show();
        if (WindowState == WindowState.Minimized)
        {
            WindowState = WindowState.Normal;
        }
        Activate();
        tray.Hide();
    }

    // ---- Store and library ---------------------------------------------------------------

    private Task Refresh()
    {
        ReloadLibrary();
        return Task.WhenAll(LoadCatalog(), CheckForUpdate(byUser: false));
    }

    private async Task LoadCatalog()
    {
        // Only the last request counts, no matter how often someone clicks.
        loading.Cancel();
        CancellationTokenSource own = loading = new CancellationTokenSource();
        catalogLoading = true;
        ShowServerState();
        ShowLists();
        List<StoreEntry> entries = [];
        UserError? error = null;
        try
        {
            entries = await StoreClient.LoadCatalog(settings.StoreServer, Lang.Current.Code, own.Token);
        }
        catch (OperationCanceledException)
        {
            return;
        }
        catch (UserError e)
        {
            error = e;
        }
        if (own != loading)
        {
            return;
        }
        catalogLoading = false;
        catalogError = error;
        catalog = entries;
        ShowServerState();
        ShowLists();
    }

    private void ReloadLibrary()
    {
        try
        {
            installed = Library.Load();
        }
        catch (Exception e) when (e is IOException or UnauthorizedAccessException)
        {
            ShowMessage(new UserError("err_files", e.Message).Text, MessageKind.Error);
        }
        ShowLists();
    }

    private List<LibraryItem> LibraryItems() =>
        [.. installed.Select(app => new LibraryItem(app, catalog.FirstOrDefault(entry => entry.Ident.Equals(app.Ident, StringComparison.OrdinalIgnoreCase))))];

    private void ShowLists()
    {
        List<LibraryItem> library = LibraryItems();
        // With several copies, the store offers the update as long as one of them needs it.
        List<StoreItem> store = [.. catalog.Select(entry => new StoreItem(entry,
            library.Where(item => item.Entry == entry).OrderByDescending(item => item.HasUpdate).FirstOrDefault()?.App))];
        foreach (StoreItem item in store)
        {
            Pictures.Load(item, item.Entry.Image, null, loading.Token);
        }
        foreach (LibraryItem item in library)
        {
            Pictures.Load(item, item.Entry?.Image, item.App.Picture, loading.Token);
        }
        Store.Show(store, settings.StoreServer, catalogLoading, catalogError);
        LibraryPage.Show(library);
        int updates = library.Count(item => item.HasUpdate);
        BadgeText.Text = updates.ToString();
        Badge.Visibility = updates > 0 ? Visibility.Visible : Visibility.Collapsed;
    }

    private void ShowServerState()
    {
        ServerHost.Text = new Uri(settings.StoreServer).Authority;
        bool open = !ServerAddress.IsProtected(settings.StoreServer);
        string state = catalogLoading ? Lang.Text("llupdate_loading")
            : catalogError is not null ? Lang.Text("llupdate_server_error") + "\n" + catalogError.Text
            : open ? Lang.Text("insecure_server")
            : Lang.Text("llupdate_ok");
        ServerDot.Fill = (Brush)FindResource(catalogLoading ? "Muted" : catalogError is not null ? "Bad" : open ? "Warn" : "Ok");
        ServerState.ToolTip = settings.StoreServer + "\n" + state;
        AutomationProperties.SetName(ServerHost, ServerHost.Text + ": " + state);
    }

    private async Task InstallOrUpdate(StoreItem item)
    {
        if (item is { HasUpdate: true, Installed: not null })
        {
            await Update([.. LibraryItems().Where(other => other.Entry == item.Entry && other.HasUpdate)]);
            return;
        }
        if (await Run(Lang.Text("install") + ": " + item.Name, (progress, cancel) =>
            WithCurrentEntry(item.Entry, _ => true, entry => Library.Install(entry, progress, cancel), cancel)))
        {
            ShowMessage(item.Name + ": " + Lang.Text("install_finished"), MessageKind.Ok);
        }
    }

    private async Task Update(List<LibraryItem> items)
    {
        int done = 0;
        foreach (LibraryItem item in items)
        {
            if (!await Run(Lang.Text("update") + ": " + item.Name, (progress, cancel) =>
                WithCurrentEntry(item.Entry!, entry => VersionNumber.IsNewer(entry.Version, item.App.Version), entry => Library.Update(item.App, entry, progress, cancel), cancel)))
            {
                return; // the message says why
            }
            done++;
        }
        if (done > 0)
        {
            ShowMessage(string.Join(", ", items.Select(item => item.Name).Distinct()) + ": " + Lang.Text("update_finished"), MessageKind.Ok);
        }
    }

    /// <summary>
    /// The list may be hours old. If the server has another package by now, the
    /// list is loaded again and the work is tried once more with the new entry.
    /// </summary>
    private async Task WithCurrentEntry(StoreEntry entry, Func<StoreEntry, bool> fits, Func<StoreEntry, Task> work, CancellationToken cancel)
    {
        try
        {
            await work(entry);
        }
        catch (UserError e) when (e is { Key: "err_checksum" } or { Key: "err_download", Detail: "HTTP 404" })
        {
            await LoadCatalog();
            cancel.ThrowIfCancellationRequested();
            StoreEntry? current = catalog.FirstOrDefault(other => other.Ident.Equals(entry.Ident, StringComparison.OrdinalIgnoreCase));
            if (current is null || current == entry || !fits(current))
            {
                throw;
            }
            await work(current);
        }
    }

    private async Task Delete(LibraryItem item)
    {
        OverlayPicture.DataContext = item;
        if (await Ask(item.Name, Lang.Text("text_wanna_delete") + "\n" + Lang.Text("delete_hint"), Lang.Text("delete"), danger: true)
            && await Run(Lang.Text("delete") + ": " + item.Name, (_, _) => Library.Delete(item.App), canCancel: false))
        {
            ShowMessage(item.Name + ": " + Lang.Text("deletion_finished"), MessageKind.Ok);
        }
    }

    // ---- Update of Suitefish itself -----------------------------------------------------------

    private bool HasClientUpdate => release is not null && VersionNumber.IsNewer(release.Version, AppInfo.Version);

    private bool CanUpdateItself => HasClientUpdate && SelfUpdate.IsPossible(release!, releaseServer);

    private async Task CheckForUpdate(bool byUser)
    {
        checking?.Cancel();
        CancellationTokenSource own = checking = new CancellationTokenSource();
        ShowUpdateState(isChecking: true);
        string server = settings.UpdateServer;
        ClientRelease? found = null;
        UserError? error = null;
        try
        {
            found = await StoreClient.LoadClientRelease(server, own.Token);
        }
        catch (OperationCanceledException)
        {
            return;
        }
        catch (UserError e)
        {
            error = e;
        }
        if (own != checking)
        {
            return; // a newer check, maybe of another server, counts
        }
        if (error is null)
        {
            (release, releaseServer) = (found, server);
        }
        releaseError = error;
        if (byUser)
        {
            dismissedVersion = "";
        }
        ShowUpdateState(isChecking: false);
    }

    private void ShowUpdateState(bool isChecking)
    {
        About.Show(isChecking ? Lang.Text("lupdate_loading")
            : releaseError is not null ? Lang.Text("lupdate_server_error") + " " + releaseError.Text
            : HasClientUpdate ? Lang.Text("client_update_title", release!.Version)
            : Lang.Text("lupdate_out_equal"), isChecking);
        if (isChecking)
        {
            return;
        }
        if (!HasClientUpdate || release!.Version == dismissedVersion)
        {
            Banner.Visibility = Visibility.Collapsed;
            return;
        }
        BannerTitle.Text = Lang.Text("client_update_title", release.Version);
        BannerText.Text = CanUpdateItself ? release.Changelog : Lang.Text("client_update_manual");
        BannerText.Visibility = BannerText.Text == "" ? Visibility.Collapsed : Visibility.Visible;
        BannerAction.Content = Lang.Text(CanUpdateItself ? "update_now" : "open_download_page");
        Banner.Visibility = Visibility.Visible;
    }

    private async Task UpdateItself()
    {
        ClientRelease target = release!;
        if (await Run(Lang.Text("client_update_running", target.Version), (progress, cancel) => SelfUpdate.Install(target, progress, cancel)))
        {
            // The new version is started already and waits until this one is gone.
            Exit();
        }
    }

    private void BannerAction_Click(object sender, RoutedEventArgs e)
    {
        if (CanUpdateItself)
        {
            Go(UpdateItself());
        }
        else
        {
            OpenLink(AppInfo.Releases);
        }
    }

    private void BannerLater_Click(object sender, RoutedEventArgs e)
    {
        dismissedVersion = release?.Version ?? "";
        Banner.Visibility = Visibility.Collapsed;
    }

    // ---- Tasks ----------------------------------------------------------------------------------

    /// <summary>Runs one task with progress and cancel button. Returns false if it did not finish.</summary>
    private async Task<bool> Run(string title, Func<IProgress<Step>, CancellationToken, Task> work, bool canCancel = true)
    {
        TaskState state = TaskState.Current;
        if (state.Busy)
        {
            return false;
        }
        HideMessage();
        using var own = new CancellationTokenSource();
        task = own;
        (state.Title, state.Step, state.Fraction, state.CanCancel, state.Busy) = (title, "", null, canCancel, true);
        try
        {
            var progress = new Progress<Step>(step =>
            {
                if (task == own)
                {
                    state.Step = Lang.Text(step.Key) + (step.Fraction is double part ? " " + part.ToString("P0") : "");
                    state.Fraction = step.Fraction;
                }
            });
            await work(progress, own.Token);
            return true;
        }
        catch (OperationCanceledException)
        {
            ShowMessage(Lang.Text("cancelled"), MessageKind.Info);
            return false;
        }
        catch (Exception e) when (e is UserError or IOException or UnauthorizedAccessException or Win32Exception)
        {
            ShowMessage(title + "\n" + (e as UserError ?? new UserError("err_files", e.Message)).Text, MessageKind.Error);
            return false;
        }
        finally
        {
            task = null;
            state.Busy = false;
            ReloadLibrary();
        }
    }

    /// <summary>For tasks nobody waits for. An unexpected error in them is still shown (see Program.cs).</summary>
    private static async void Go(Task work) => await work;

    private void Cancel_Click(object sender, RoutedEventArgs e) => task?.Cancel();

    private void Try(Action action)
    {
        try
        {
            action();
        }
        catch (Exception e) when (e is UserError or Win32Exception)
        {
            ShowMessage((e as UserError ?? new UserError("err_start", e.Message)).Text, MessageKind.Error);
        }
    }

    // ---- Messages, details and questions -----------------------------------------------------------

    private enum MessageKind { Ok, Info, Error }

    private void ShowMessage(string text, MessageKind kind)
    {
        var colour = (Brush)FindResource(kind switch { MessageKind.Ok => "Ok", MessageKind.Info => "Muted", _ => "Bad" });
        Message.BorderBrush = colour;
        MessageIcon.Foreground = colour;
        MessageIcon.Text = kind switch { MessageKind.Ok => "\uE73E", MessageKind.Info => "\uE946", _ => "\uE7BA" };
        MessageText.Text = text;
        Message.Visibility = Visibility.Visible;
        messageTimer.Stop();
        if (kind != MessageKind.Error) // errors stay until they are closed
        {
            messageTimer.Start();
        }
    }

    private void HideMessage()
    {
        messageTimer.Stop();
        Message.Visibility = Visibility.Collapsed;
    }

    private void MessageClose_Click(object sender, RoutedEventArgs e) => HideMessage();

    private async Task ShowDetails(StoreItem item)
    {
        StoreEntry entry = item.Entry;
        var facts = new List<(string, string)> { ("version", entry.Version) };
        if (item.Installed is not null)
        {
            facts.Add(("installed", item.Installed.Version));
        }
        facts.AddRange([("author", entry.Author), ("license", entry.License), ("category", entry.Category),
            ("size", entry.Package.Size > 0 ? Lang.Size(entry.Package.Size) : ""), ("identifier", entry.Ident)]);
        // An installed software can be installed once more, as a second and separate copy.
        string action = Lang.Text(item.HasUpdate ? "update" : item.IsCurrent ? "install_again" : "install");
        if (await ShowOverlay(item, facts, entry.Changelog, entry.Website, action, TaskState.Current.Idle))
        {
            await InstallOrUpdate(item);
        }
    }

    private async Task ShowDetails(LibraryItem item)
    {
        List<(string, string)> facts = [("version", item.App.Version), ("latest_version", item.Entry?.Version ?? ""), ("author", item.App.Author),
            ("license", item.App.License), ("identifier", item.App.Ident), ("folder", item.App.Folder)];
        bool update = item.HasUpdate && TaskState.Current.Idle;
        if (!await ShowOverlay(item, facts, item.Entry?.Changelog ?? "", item.Entry?.Website, Lang.Text(update ? "update" : "start"), true))
        {
            return;
        }
        if (update)
        {
            await Update([item]);
        }
        else
        {
            Try(() => Library.Start(item.App));
        }
    }

    private Task<bool> ShowOverlay(SoftwareItem item, List<(string Key, string Value)> facts, string changelog, Uri? website, string action, bool enabled)
    {
        OverlayPicture.DataContext = item;
        OverlayMore.Children.Clear();
        if (changelog != "")
        {
            OverlayMore.Children.Add(new TextBlock { Text = Lang.Text("whats_new"), FontWeight = FontWeights.SemiBold, Margin = new Thickness(0, 18, 0, 4) });
            OverlayMore.Children.Add(new TextBlock { Text = changelog, Style = (Style)FindResource("Quiet") });
        }
        var table = new Grid { Margin = new Thickness(0, 18, 0, 0) };
        table.ColumnDefinitions.Add(new ColumnDefinition { Width = GridLength.Auto, MinWidth = 120 });
        table.ColumnDefinitions.Add(new ColumnDefinition());
        void Row(string key, UIElement value)
        {
            var label = new TextBlock { Text = Lang.Text(key), Style = (Style)FindResource("Quiet"), Margin = new Thickness(0, 0, 18, 6) };
            table.RowDefinitions.Add(new RowDefinition { Height = GridLength.Auto });
            Grid.SetRow(label, table.RowDefinitions.Count - 1);
            Grid.SetRow(value, table.RowDefinitions.Count - 1);
            Grid.SetColumn(value, 1);
            table.Children.Add(label);
            table.Children.Add(value);
        }
        foreach ((string key, string value) in facts.Where(fact => fact.Value != ""))
        {
            Row(key, new TextBlock { Text = value, FontSize = 13, TextWrapping = TextWrapping.Wrap });
        }
        if (website is not null)
        {
            var link = new Button { Content = website.AbsoluteUri, Style = (Style)FindResource("LinkButton"), FontSize = 13, VerticalAlignment = VerticalAlignment.Top };
            link.Click += (_, _) => OpenLink(website.AbsoluteUri);
            Row("website", link);
        }
        OverlayMore.Children.Add(table);
        return OpenOverlay(item.Name, item.Description, action, "Primary", Lang.Text("close"), enabled);
    }

    private Task<bool> Ask(string title, string text, string yes, bool danger)
    {
        OverlayMore.Children.Clear();
        return OpenOverlay(title, text, yes, danger ? "Danger" : "Primary", Lang.Text("cancel"), true);
    }

    private Task<bool> OpenOverlay(string title, string text, string yes, string yesStyle, string no, bool enabled)
    {
        CloseOverlay(false);
        OverlayTitle.Text = title;
        OverlayFacts.Text = "";
        OverlayPicture.Visibility = OverlayPicture.DataContext is SoftwareItem ? Visibility.Visible : Visibility.Collapsed;
        OverlayText.Text = text;
        OverlayText.Visibility = text == "" ? Visibility.Collapsed : Visibility.Visible;
        OverlayYes.Content = yes;
        OverlayYes.Style = (Style)FindResource(yesStyle);
        OverlayYes.IsEnabled = enabled;
        OverlayNo.Content = no;
        focusBefore = Keyboard.FocusedElement;
        Overlay.Visibility = Visibility.Visible;
        question = new TaskCompletionSource<bool>();
        // Dangerous answers are never the preselected ones.
        (yesStyle == "Danger" || !enabled ? OverlayNo : OverlayYes).Focus();
        return question.Task;
    }

    private void CloseOverlay(bool answer)
    {
        if (question is not { } open)
        {
            return;
        }
        question = null;
        Overlay.Visibility = Visibility.Collapsed;
        focusBefore?.Focus();
        open.SetResult(answer);
    }

    private void OverlayYes_Click(object sender, RoutedEventArgs e) => CloseOverlay(true);

    private void OverlayNo_Click(object sender, RoutedEventArgs e) => CloseOverlay(false);

    private void Overlay_MouseDown(object sender, MouseButtonEventArgs e) => CloseOverlay(false);

    private void Card_MouseDown(object sender, MouseButtonEventArgs e) => e.Handled = true;

    /// <summary>Opens a website in the browser. Never anything else, because some addresses come from servers.</summary>
    private void OpenLink(string address)
    {
        if (Uri.TryCreate(address, UriKind.Absolute, out Uri? uri) && (uri.Scheme == Uri.UriSchemeHttps || uri.Scheme == Uri.UriSchemeHttp))
        {
            Try(() => Process.Start(new ProcessStartInfo(uri.AbsoluteUri) { UseShellExecute = true })?.Dispose());
        }
    }

    // ---- Window -------------------------------------------------------------------------------------

    private void Nav_Checked(object sender, RoutedEventArgs e)
    {
        Store.Visibility = sender == NavStore ? Visibility.Visible : Visibility.Collapsed;
        LibraryPage.Visibility = sender == NavLibrary ? Visibility.Visible : Visibility.Collapsed;
        SettingsPage.Visibility = sender == NavSettings ? Visibility.Visible : Visibility.Collapsed;
        About.Visibility = sender == NavAbout ? Visibility.Visible : Visibility.Collapsed;
        if (sender == NavSettings)
        {
            SettingsPage.Show(settings);
        }
    }

    private void SettingsSaved()
    {
        tray.Translate();
        ShowMessage(Lang.Text("settings_saved"), MessageKind.Ok);
        // What was loaded belongs to the old server or language.
        catalog = [];
        catalogError = null;
        release = null;
        releaseError = null;
        Go(Refresh());
    }

    private void Window_KeyDown(object sender, KeyEventArgs e)
    {
        if (question is not null)
        {
            if (e.Key == Key.Escape)
            {
                CloseOverlay(false);
                e.Handled = true;
            }
            return;
        }
        if (e.Key == Key.F5)
        {
            Go(Refresh());
            e.Handled = true;
        }
        else if (e.Key == Key.F && Keyboard.Modifiers == ModifierKeys.Control)
        {
            if (NavLibrary.IsChecked == true)
            {
                LibraryPage.FocusSearch();
            }
            else
            {
                NavStore.IsChecked = true;
                Store.FocusSearch();
            }
            e.Handled = true;
        }
    }

    private void Minimize_Click(object sender, RoutedEventArgs e) => WindowState = WindowState.Minimized;

    private void Maximize_Click(object sender, RoutedEventArgs e) =>
        WindowState = WindowState == WindowState.Maximized ? WindowState.Normal : WindowState.Maximized;

    private void Close_Click(object sender, RoutedEventArgs e) => Close();

    protected override void OnClosing(CancelEventArgs e)
    {
        base.OnClosing(e);
        if (exiting)
        {
            return;
        }
        e.Cancel = true;
        if (settings.CloseToTray)
        {
            tray.Show();
            Hide();
        }
        else
        {
            // Not from here: a window cannot be shown or asked anything while it is closing.
            Dispatcher.BeginInvoke(Quit);
        }
    }

    /// <summary>Ends the program, but asks first if a task would be interrupted.</summary>
    private async void Quit()
    {
        if (TaskState.Current.Busy)
        {
            ShowAgain();
            OverlayPicture.DataContext = null;
            if (!await Ask("Suitefish", Lang.Text("task_running"), Lang.Text("exit"), danger: true))
            {
                return;
            }
        }
        Exit();
    }

    private void Exit()
    {
        exiting = true;
        tray.Dispose();
        Application.Current.Shutdown();
    }
}
