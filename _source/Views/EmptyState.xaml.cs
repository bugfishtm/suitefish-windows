using System.Windows;
using System.Windows.Controls;

namespace suitefish.Views;

/// <summary>What a list shows instead of nothing.</summary>
internal sealed partial class EmptyState : UserControl
{
    public event Action? ActionRequested;

    public EmptyState() => InitializeComponent();

    public void Show(string symbol, string title, string text = "", string action = "")
    {
        Symbol.Text = symbol;
        Title.Text = title;
        Text.Text = text;
        Text.Visibility = text == "" ? Visibility.Collapsed : Visibility.Visible;
        Action.Content = action;
        Action.Visibility = action == "" ? Visibility.Collapsed : Visibility.Visible;
        Visibility = Visibility.Visible;
    }

    private void Action_Click(object sender, RoutedEventArgs e) => ActionRequested?.Invoke();
}
