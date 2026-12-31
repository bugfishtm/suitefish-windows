using System.Windows;
using System.Windows.Controls;
using suitefish.Core;

namespace suitefish.Views;

internal sealed partial class StoreView : UserControl
{
    private IReadOnlyList<StoreItem> items = [];
    private string category = "";
    private bool filling;

    public event Action<StoreItem>? InstallRequested;
    public event Action<StoreItem>? DetailsRequested;
    public event Action? RefreshRequested;

    public StoreView()
    {
        InitializeComponent();
        Empty.ActionRequested += () => RefreshRequested?.Invoke();
    }

    public void Show(IReadOnlyList<StoreItem> list, string server, bool loading, UserError? error)
    {
        items = list;
        ServerText.Text = new Uri(server).Authority;
        FillCategories();
        ShowMatching();
        if (list.Count > 0)
        {
            return;
        }
        if (error is not null)
        {
            Empty.Show("\uE774", Lang.Text("llupdate_server_error"), error.Text, Lang.Text("try_again"));
        }
        else if (loading)
        {
            Empty.Show("\uE895", Lang.Text("llupdate_loading"));
        }
        else
        {
            Empty.Show("\uE719", Lang.Text("store_empty"));
        }
    }

    public void FocusSearch() => SearchBox.Focus();

    private void FillCategories()
    {
        string[] names = [.. items.Select(item => item.Entry.Category).Where(name => name != "").Distinct().Order(StringComparer.CurrentCultureIgnoreCase)];
        filling = true;
        CategoryBox.ItemsSource = names.Prepend(Lang.Text("all_categories")).ToList();
        CategoryBox.SelectedIndex = Array.IndexOf(names, category) + 1;
        CategoryBox.Visibility = names.Length > 0 ? Visibility.Visible : Visibility.Collapsed;
        filling = false;
        if (CategoryBox.SelectedIndex == 0)
        {
            category = "";
        }
    }

    private void ShowMatching()
    {
        string search = SearchBox.Text.Trim();
        List<StoreItem> found = [.. items.Where(item => (category == "" || item.Entry.Category == category) && item.Matches(search))];
        Cards.ItemsSource = found;
        if (found.Count > 0)
        {
            Empty.Visibility = Visibility.Collapsed;
        }
        else if (items.Count > 0)
        {
            Empty.Show("\uE721", Lang.Text("no_results"));
        }
    }

    private void Search_Changed(object sender, TextChangedEventArgs e) => ShowMatching();

    private void Filter_Changed(object sender, SelectionChangedEventArgs e)
    {
        if (!filling)
        {
            category = CategoryBox.SelectedIndex > 0 ? (string)CategoryBox.SelectedItem : "";
            ShowMatching();
        }
    }

    private void Refresh_Click(object sender, RoutedEventArgs e) => RefreshRequested?.Invoke();

    private void Card_Click(object sender, RoutedEventArgs e) => DetailsRequested?.Invoke((StoreItem)((FrameworkElement)sender).DataContext);

    private void Install_Click(object sender, RoutedEventArgs e)
    {
        e.Handled = true; // the button is inside the card
        InstallRequested?.Invoke((StoreItem)((FrameworkElement)sender).DataContext);
    }
}
