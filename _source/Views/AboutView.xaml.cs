using System.Windows;
using System.Windows.Controls;
using suitefish.Core;

namespace suitefish.Views;

internal sealed partial class AboutView : UserControl
{
    public event Action? CheckRequested;
    public event Action<string>? LinkRequested;

    public AboutView()
    {
        InitializeComponent();
        WebsiteLink.Content = AppInfo.Website;
        GitHubLink.Content = AppInfo.GitHub;
        DocumentationLink.Content = AppInfo.Documentation;
    }

    public void Show(string status, bool checking)
    {
        VersionText.Text = Lang.Text("version") + " " + AppInfo.Version;
        UpdateStatus.Text = status;
        CheckButton.IsEnabled = !checking;
    }

    private void Check_Click(object sender, RoutedEventArgs e) => CheckRequested?.Invoke();

    private void Link_Click(object sender, RoutedEventArgs e) => LinkRequested?.Invoke((string)((Button)sender).Content);
}
