using System.Collections.Concurrent;
using System.ComponentModel;
using System.Runtime.CompilerServices;
using System.Windows.Automation.Peers;
using System.Windows.Controls;
using System.Windows.Media;
using System.Windows.Media.Imaging;
using suitefish.Core;

namespace suitefish.Views;

internal abstract class Observable : INotifyPropertyChanged
{
    public event PropertyChangedEventHandler? PropertyChanged;

    protected void Set<T>(ref T field, T value, [CallerMemberName] string name = "")
    {
        if (!EqualityComparer<T>.Default.Equals(field, value))
        {
            field = value;
            Raise(name);
        }
    }

    protected void Raise(string name) => PropertyChanged?.Invoke(this, new PropertyChangedEventArgs(name));
}

/// <summary>The one task that can run at a time. Buttons that would start another one are off meanwhile.</summary>
internal sealed class TaskState : Observable
{
    public static TaskState Current { get; } = new();

    private bool busy;
    private bool canCancel;
    private string title = "";
    private string step = "";
    private double? fraction;

    public bool Busy
    {
        get => busy;
        set { Set(ref busy, value); Raise(nameof(Idle)); }
    }

    public bool Idle => !busy;
    public bool CanCancel { get => canCancel; set => Set(ref canCancel, value); }
    public string Title { get => title; set => Set(ref title, value); }
    public string Step { get => step; set => Set(ref step, value); }

    public double? Fraction
    {
        get => fraction;
        set { Set(ref fraction, value); Raise(nameof(Unknown)); Raise(nameof(Value)); }
    }

    public bool Unknown => fraction is null;
    public double Value => fraction ?? 1;
}

/// <summary>What store and library show about one software.</summary>
internal abstract class SoftwareItem : Observable
{
    private ImageSource? picture;

    public abstract string Name { get; }
    public abstract string Description { get; }
    public string OneLine => Description.ReplaceLineEndings(" ");
    public ImageSource? Picture { get => picture; set { Set(ref picture, value); Raise(nameof(HasPicture)); } }
    public bool HasPicture => picture is not null;

    public abstract bool Matches(string search);

    protected static string Join(params string[] parts) => string.Join("  ·  ", parts.Where(part => part != ""));

    protected static bool Contains(string search, params string[] texts) =>
        texts.Any(text => text.Contains(search, StringComparison.CurrentCultureIgnoreCase));
}

/// <summary>A software in the store. Installed is the copy in the library that an update would replace.</summary>
internal sealed class StoreItem(StoreEntry entry, InstalledApp? installed) : SoftwareItem
{
    public StoreEntry Entry { get; } = entry;
    public InstalledApp? Installed { get; } = installed;
    public override string Name => Entry.Name;
    public override string Description => Entry.Description;
    public string Facts => Join(Entry.Version, Entry.Author, Entry.License);
    public bool HasUpdate => Installed is not null && VersionNumber.IsNewer(Entry.Version, Installed.Version);
    public bool IsCurrent => Installed is not null && !HasUpdate;
    public bool IsNew => Installed is null;

    public override bool Matches(string search) => Contains(search, Entry.Name, Entry.Ident, Entry.Description, Entry.Author, Entry.Category);
}

/// <summary>An installed software. Entry is the same software in the store, if it is there.</summary>
internal sealed class LibraryItem(InstalledApp app, StoreEntry? entry) : SoftwareItem
{
    public InstalledApp App { get; } = app;
    public StoreEntry? Entry { get; } = entry;
    public override string Name => Entry?.Name ?? App.Name;
    public override string Description => Entry is { Description: not "" } ? Entry.Description : App.Description;
    public string Facts => Join(App.Version == "" ? "" : Lang.Text("version") + " " + App.Version, App.Author);
    public bool HasUpdate => Entry is not null && VersionNumber.IsNewer(Entry.Version, App.Version);
    public string UpdateText => HasUpdate ? "  ·  " + Lang.Text("update_to", Entry!.Version) : "";

    public override bool Matches(string search) => Contains(search, Name, App.Ident, Description, App.Author);
}

/// <summary>Loads the pictures of the lists in the background and keeps them.</summary>
internal static class Pictures
{
    private static readonly ConcurrentDictionary<string, ImageSource?> Loaded = new();
    private static readonly SemaphoreSlim Slots = new(4);
    private const int MaxSide = 640;
    private const long MaxPixels = 100_000_000;

    public static async void Load(SoftwareItem item, Uri? address, string? file, CancellationToken cancel)
    {
        string key = address?.AbsoluteUri ?? file ?? "";
        if (key == "")
        {
            return;
        }
        try
        {
            if (!Loaded.TryGetValue(key, out ImageSource? picture))
            {
                await Slots.WaitAsync(cancel);
                try
                {
                    picture = await Task.Run(async () =>
                    {
                        byte[]? data = address is not null ? await StoreClient.LoadImage(address, cancel) : null;
                        return Decode(data) ?? Decode(file is null ? null : await File.ReadAllBytesAsync(file, cancel));
                    }, cancel);
                    if (picture is not null)
                    {
                        Loaded[key] = picture;
                    }
                }
                finally
                {
                    Slots.Release();
                }
            }
            item.Picture = picture;
        }
        catch (Exception e) when (e is OperationCanceledException or IOException or UnauthorizedAccessException)
        {
            // Without a picture the logo is shown.
        }
    }

    private static BitmapImage? Decode(byte[]? data)
    {
        if (data is null)
        {
            return null;
        }
        try
        {
            // Only the header is read here. A few bytes can describe a picture of any size.
            BitmapFrame real = BitmapFrame.Create(new MemoryStream(data), BitmapCreateOptions.DelayCreation | BitmapCreateOptions.IgnoreColorProfile, BitmapCacheOption.None);
            (int width, int height) = (real.PixelWidth, real.PixelHeight);
            if ((long)width * height > MaxPixels)
            {
                return null;
            }
            var image = new BitmapImage();
            image.BeginInit();
            image.CacheOption = BitmapCacheOption.OnLoad;
            image.CreateOptions = BitmapCreateOptions.IgnoreColorProfile;
            if (Math.Max(width, height) > MaxSide) // only ever smaller, never larger
            {
                if (width >= height) { image.DecodePixelWidth = MaxSide; } else { image.DecodePixelHeight = MaxSide; }
            }
            image.StreamSource = new MemoryStream(data);
            image.EndInit();
            image.Freeze();
            return image;
        }
        catch (Exception e) when (e is NotSupportedException or FileFormatException or ArgumentException or ArithmeticException or IOException
            or InvalidOperationException or OutOfMemoryException or System.Runtime.InteropServices.COMException)
        {
            return null; // not a picture that Windows can read
        }
    }
}

/// <summary>
/// A list whose cards are read directly by screen readers. The standard list puts
/// an extra object around every entry, and after a search these objects still
/// describe the old cards.
/// </summary>
internal sealed class CardList : ItemsControl
{
    protected override AutomationPeer OnCreateAutomationPeer() => new FrameworkElementAutomationPeer(this);
}

/// <summary>Lays out cards in as many equal columns as fit.</summary>
internal sealed class CardPanel : Panel
{
    private const double Gap = 12;

    public double MinCardWidth { get; set; } = 340;

    private int Columns(double width) => Math.Max(1, (int)((width + Gap) / (MinCardWidth + Gap)));

    protected override System.Windows.Size MeasureOverride(System.Windows.Size available)
    {
        double width = double.IsInfinity(available.Width) ? MinCardWidth : available.Width;
        return new System.Windows.Size(width, Place(width, measure: true));
    }

    protected override System.Windows.Size ArrangeOverride(System.Windows.Size final)
    {
        Place(final.Width, measure: false);
        return final;
    }

    private double Place(double width, bool measure)
    {
        int columns = Columns(width);
        double card = Math.Floor((width - Gap * (columns - 1)) / columns); // half pixels would cut the right border
        double top = 0;
        for (int first = 0; first < InternalChildren.Count; first += columns)
        {
            int end = Math.Min(first + columns, InternalChildren.Count);
            double height = 0;
            for (int i = first; i < end; i++)
            {
                if (measure)
                {
                    InternalChildren[i].Measure(new System.Windows.Size(card, double.PositiveInfinity));
                }
                height = Math.Max(height, InternalChildren[i].DesiredSize.Height);
            }
            for (int i = first; i < end && !measure; i++)
            {
                InternalChildren[i].Arrange(new System.Windows.Rect((i - first) * (card + Gap), top, card, height));
            }
            top += height + Gap;
        }
        return Math.Max(0, top - Gap);
    }
}
