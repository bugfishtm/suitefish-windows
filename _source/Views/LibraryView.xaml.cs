using System.Windows;
using System.Windows.Controls;
using System.Windows.Controls.Primitives;
using suitefish.Core;

namespace suitefish.Views;

internal sealed partial class LibraryView : UserControl
{
    private IReadOnlyList<LibraryItem> items = [];

    public event Action<LibraryItem>? StartRequested;
    public event Action<LibraryItem>? UpdateRequested;
    public event Action<LibraryItem>? FolderRequested;
    public event Action<LibraryItem>? DeleteRequested;
    public event Action<LibraryItem>? DetailsRequested;
    public event Action? UpdateAllRequested;
    public event Action? RefreshRequested;
    public event Action? StoreRequested;

    public LibraryView()
    {
        InitializeComponent();
        Empty.ActionRequested += () => StoreRequested?.Invoke();
    }

    public void Show(IReadOnlyList<LibraryItem> list)
    {
        items = list;
        int updates = list.Count(item => item.HasUpdate);
        CountText.Text = Lang.Text("installed") + ": " + list.Count + (updates > 0 ? "  ·  " + Lang.Text("updates_available") + ": " + updates : "");
        UpdateAllButton.Visibility = updates > 1 ? Visibility.Visible : Visibility.Collapsed;
        ShowMatching();
    }

    public void FocusSearch() => SearchBox.Focus();

    private void ShowMatching()
    {
        List<LibraryItem> found = [.. items.Where(item => item.Matches(SearchBox.Text.Trim()))];
        Rows.ItemsSource = found;
        if (found.Count > 0)
        {
            Empty.Visibility = Visibility.Collapsed;
        }
        else if (items.Count > 0)
        {
            Empty.Show("\uE721", Lang.Text("no_results"));
        }
        else
        {
            Empty.Show("\uE8F1", Lang.Text("library_empty"), Lang.Text("library_empty_hint"), Lang.Text("open_store"));
        }
    }

    private static LibraryItem Item(object sender) => (LibraryItem)((FrameworkElement)sender).DataContext;

    private void Search_Changed(object sender, TextChangedEventArgs e) => ShowMatching();

    private void Refresh_Click(object sender, RoutedEventArgs e) => RefreshRequested?.Invoke();

    private void UpdateAll_Click(object sender, RoutedEventArgs e) => UpdateAllRequested?.Invoke();

    private void Card_Click(object sender, RoutedEventArgs e) => DetailsRequested?.Invoke(Item(sender));

    private void Start_Click(object sender, RoutedEventArgs e)
    {
        e.Handled = true;
        StartRequested?.Invoke(Item(sender));
    }

    private void Update_Click(object sender, RoutedEventArgs e)
    {
        e.Handled = true;
        UpdateRequested?.Invoke(Item(sender));
    }

    private void More_Click(object sender, RoutedEventArgs e)
    {
        e.Handled = true;
        LibraryItem item = Item(sender);
        var menu = new ContextMenu { PlacementTarget = (UIElement)sender, Placement = PlacementMode.Bottom };
        void Add(string symbol, string key, Action<LibraryItem>? action, bool enabled = true)
        {
            var entry = new MenuItem { Tag = symbol, Header = Lang.Text(key), IsEnabled = enabled };
            entry.Click += (_, _) => action?.Invoke(item);
            menu.Items.Add(entry);
        }
        Add("\uE946", "details", DetailsRequested);
        Add("\uE838", "open_folder", FolderRequested);
        Add("\uE74D", "delete", DeleteRequested, TaskState.Current.Idle);
        menu.IsOpen = true;
    }
}
