using suitefish.Core;
using Forms = System.Windows.Forms;

namespace suitefish.Views;

/// <summary>The symbol next to the clock while the window is closed to the tray.</summary>
internal sealed class Tray : IDisposable
{
    private readonly Action open;
    private readonly Action quit;
    private readonly Forms.NotifyIcon icon;

    public Tray(Action open, Action quit)
    {
        this.open = open;
        this.quit = quit;
        using Stream file = System.Windows.Application.GetResourceStream(new Uri("/suitefish;component/Images/favicon.ico", UriKind.Relative)).Stream;
        icon = new Forms.NotifyIcon { Icon = new System.Drawing.Icon(file), Text = "Suitefish", ContextMenuStrip = new Forms.ContextMenuStrip() };
        icon.MouseDoubleClick += (_, _) => open();
        Translate();
    }

    public void Translate()
    {
        icon.ContextMenuStrip!.Items.Clear();
        icon.ContextMenuStrip.Items.Add(Lang.Text("open"), null, (_, _) => open());
        icon.ContextMenuStrip.Items.Add(Lang.Text("exit"), null, (_, _) => quit());
    }

    public void Show() => icon.Visible = true;

    public void Hide() => icon.Visible = false;

    public void Dispose()
    {
        icon.Visible = false; // otherwise the symbol stays until the mouse moves over it
        icon.Dispose();
    }
}
