using System.Windows;
using Microsoft.Data.Sqlite;
using suitefish.Core;
using suitefish.Views;

namespace suitefish;

internal static class Program
{
    // Same name as in version 1.0, so that old and new never run at the same time.
    private const string MutexName = "btmx658-suitefish-software-mutex";
    private const string ShowName = "btmx658-suitefish-software-show";

    [STAThread]
    private static int Main(string[] args)
    {
        if (args.Contains(SelfUpdate.SelfCheckArgument))
        {
            return SelfCheck();
        }
        bool updated = args.Contains(SelfUpdate.UpdatedArgument);
        Lang.Current.Use(Lang.OfWindows());

        // After an update, the old version needs a moment to close.
        using Mutex? single = Claim(updated ? TimeSpan.FromSeconds(30) : TimeSpan.Zero);
        if (single is null)
        {
            ShowRunning();
            return 0;
        }

        Settings settings;
        FileStream? folderLock = null;
        try
        {
            folderLock = LockFolder(updated ? TimeSpan.FromSeconds(30) : TimeSpan.Zero);
            if (folderLock is null)
            {
                MessageBox.Show(Lang.Text("already_running"), "Suitefish", MessageBoxButton.OK, MessageBoxImage.Information);
                return 0;
            }
            Directory.CreateDirectory(AppInfo.Apps);
            FileSwap.CleanCache();
            settings = new Settings();
        }
        catch (Exception e) when (e is IOException or UnauthorizedAccessException or SqliteException)
        {
            folderLock?.Dispose();
            MessageBox.Show(Lang.Text("err_write") + "\n\n" + AppInfo.Root + "\n" + e.Message, "Suitefish", MessageBoxButton.OK, MessageBoxImage.Error);
            return 1;
        }
        using FileStream held = folderLock;
        Lang.Current.Use(settings.LanguageCode);

        var app = new Application { ShutdownMode = ShutdownMode.OnExplicitShutdown };
        app.Resources.MergedDictionaries.Add(new ResourceDictionary { Source = new Uri("/suitefish;component/Themes/Theme.xaml", UriKind.Relative) });
        app.DispatcherUnhandledException += (_, e) =>
        {
            MessageBox.Show(Lang.Text("error") + ": " + e.Exception.Message, "Suitefish", MessageBoxButton.OK, MessageBoxImage.Error);
            e.Handled = true;
        };

        var window = new MainWindow(settings);
        // A second start only brings the window to the front, also out of the tray.
        using var show = new EventWaitHandle(false, EventResetMode.AutoReset, ShowName);
        RegisteredWaitHandle waiting = ThreadPool.RegisterWaitForSingleObject(show,
            (_, _) => app.Dispatcher.BeginInvoke(window.ShowAgain), null, Timeout.Infinite, executeOnlyOnce: false);
        app.Startup += async (_, _) =>
        {
            window.Show();
            await window.Begin(updated);
        };
        int code = app.Run();
        waiting.Unregister(null);
        return code;
    }

    /// <summary>Makes this the only running Suitefish, or returns null if there is one already.</summary>
    private static Mutex? Claim(TimeSpan patience)
    {
        DateTime end = DateTime.UtcNow + patience;
        while (true)
        {
            var mutex = new Mutex(false, MutexName, out bool isFirst);
            if (isFirst)
            {
                return mutex;
            }
            mutex.Dispose();
            if (DateTime.UtcNow >= end)
            {
                return null;
            }
            Thread.Sleep(100);
        }
    }

    /// <summary>
    /// Another Windows user can be signed in at the same time and use the same
    /// folder. The mutex does not see that, but this file does. Windows deletes it
    /// when Suitefish ends, no matter how. Returns null if the folder is in use.
    /// </summary>
    private static FileStream? LockFolder(TimeSpan patience)
    {
        DateTime end = DateTime.UtcNow + patience;
        while (true)
        {
            try
            {
                return new FileStream(Path.Combine(AppInfo.Root, "suitefish.lock"), FileMode.OpenOrCreate, FileAccess.ReadWrite, FileShare.None, 1, FileOptions.DeleteOnClose);
            }
            catch (IOException e) when (e.HResult == unchecked((int)0x80070020)) // open somewhere else
            {
                if (DateTime.UtcNow >= end)
                {
                    return null;
                }
                Thread.Sleep(100);
            }
        }
    }

    private static void ShowRunning()
    {
        if (EventWaitHandle.TryOpenExisting(ShowName, out EventWaitHandle? show))
        {
            using (show)
            {
                show.Set();
            }
            return;
        }
        MessageBox.Show(Lang.Text("already_running"), "Suitefish", MessageBoxButton.OK, MessageBoxImage.Information);
    }

    /// <summary>
    /// Started by an older version before it installs this one. That this code
    /// runs at all shows that the right .NET is there. Nothing is written.
    /// </summary>
    private static int SelfCheck()
    {
        try
        {
            Settings.CheckEngine();
            return typeof(MainWindow).Assembly.GetName().Version is null ? 1 : 0;
        }
        catch (Exception)
        {
            return 1;
        }
    }
}
