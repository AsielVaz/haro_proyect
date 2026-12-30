using System;
using System.Diagnostics;
using System.IO;
using System.Net;
using System.Reflection;
using System.Security.Cryptography;
using System.Text;
using System.Threading.Tasks;
using System.Web.Script.Serialization;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Markup;
using System.Windows.Media.Imaging;
using Microsoft.Win32;

[assembly: AssemblyTitle("Haro Kling")]
[assembly: AssemblyCompany("efficientdata.llc")]
[assembly: AssemblyProduct("Haro Kling")]
[assembly: AssemblyDescription("Instalador y conector de video de Haro Kling")]
[assembly: AssemblyVersion("1.2.0.0")]

class HaroKling
{
    static readonly string Home = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "HaroKling");
    static readonly string Node = Path.Combine(Home, "node-24.24.0.exe");
    static readonly string Script = Path.Combine(Home, "haro-kling.cjs");
    static readonly string Installed = Path.Combine(Home, "HaroKling.exe");
    static readonly string Self = Assembly.GetExecutingAssembly().Location;
    const string Ready = "Vuelve a Haro, selecciona las fotos del auto y pulsa «Abrir Kling».";
    const string Starting = "Para crear y recortar videos desde Haro, instalaremos Node.js, Kling CLI y FFmpeg solo para tu usuario.";
    const string Failed = "Comprueba tu conexión y vuelve a ejecutar el instalador de Haro Kling.";

    const string View = @"
<Window xmlns='http://schemas.microsoft.com/winfx/2006/xaml/presentation'
    Title='Haro Kling' Width='480' SizeToContent='Height' ResizeMode='CanMinimize'
    WindowStartupLocation='CenterScreen' FontFamily='Segoe UI' FontSize='14'
    Background='White' Foreground='#111B31' UseLayoutRounding='True'>
    <Window.Resources>
        <Style TargetType='Button'>
            <Setter Property='Padding' Value='21,9'/>
            <Setter Property='MinWidth' Value='94'/>
            <Setter Property='Margin' Value='10,0,0,0'/>
            <Setter Property='FontWeight' Value='SemiBold'/>
            <Setter Property='Cursor' Value='Hand'/>
            <Setter Property='Template'>
                <Setter.Value>
                    <ControlTemplate TargetType='Button'>
                        <Border Name='box' Background='{TemplateBinding Background}' CornerRadius='7'
                                BorderBrush='{TemplateBinding BorderBrush}' BorderThickness='1' Padding='{TemplateBinding Padding}'>
                            <ContentPresenter HorizontalAlignment='Center' VerticalAlignment='Center'/>
                        </Border>
                        <ControlTemplate.Triggers>
                            <Trigger Property='IsMouseOver' Value='True'><Setter TargetName='box' Property='Opacity' Value='0.86'/></Trigger>
                            <Trigger Property='IsPressed' Value='True'><Setter TargetName='box' Property='Opacity' Value='0.75'/></Trigger>
                            <Trigger Property='IsKeyboardFocused' Value='True'><Setter TargetName='box' Property='BorderBrush' Value='#142644'/></Trigger>
                        </ControlTemplate.Triggers>
                    </ControlTemplate>
                </Setter.Value>
            </Setter>
        </Style>
    </Window.Resources>
    <StackPanel Background='White'>
        <StackPanel Margin='28,25,28,22'>
            <StackPanel Orientation='Horizontal'>
                <Image Name='logo' Width='46' Height='48' Stretch='Uniform'
                       RenderOptions.BitmapScalingMode='HighQuality' AutomationProperties.Name='efficientdata.llc'/>
                <StackPanel Margin='12,0,0,0' VerticalAlignment='Center'>
                    <TextBlock FontWeight='Bold' FontSize='18'>Haro Kling</TextBlock>
                    <TextBlock Foreground='#455C74' FontSize='13'>efficientdata.llc</TextBlock>
                </StackPanel>
            </StackPanel>
            <TextBlock Name='heading' Margin='0,20,0,6' TextWrapping='Wrap' FontWeight='SemiBold' FontSize='23'/>
            <TextBlock Name='detail' MinHeight='48' LineHeight='22' Foreground='#44536C' TextWrapping='Wrap'/>
            <ProgressBar Name='loader' Height='5' Margin='0,18,0,3' AutomationProperties.Name='Progreso'>
                <ProgressBar.Template>
                    <ControlTemplate TargetType='ProgressBar'>
                        <Grid ClipToBounds='True'>
                            <Border CornerRadius='2.5' Background='#E7EBF1'/>
                            <Border Name='pulse' CornerRadius='2.5' Width='112' Background='#2089E1' HorizontalAlignment='Left'>
                                <Border.RenderTransform><TranslateTransform/></Border.RenderTransform>
                            </Border>
                        </Grid>
                        <ControlTemplate.Triggers>
                            <Trigger Property='IsIndeterminate' Value='True'>
                                <Trigger.EnterActions>
                                    <BeginStoryboard Name='movement'>
                                        <Storyboard>
                                            <DoubleAnimation Storyboard.TargetName='pulse' Storyboard.TargetProperty='(UIElement.RenderTransform).(TranslateTransform.X)'
                                                From='0' To='306' Duration='0:0:1.15' AutoReverse='True' RepeatBehavior='Forever'
                                                AccelerationRatio='0.32' DecelerationRatio='0.32'/>
                                        </Storyboard>
                                    </BeginStoryboard>
                                </Trigger.EnterActions>
                                <Trigger.ExitActions><RemoveStoryboard BeginStoryboardName='movement'/></Trigger.ExitActions>
                            </Trigger>
                        </ControlTemplate.Triggers>
                    </ControlTemplate>
                </ProgressBar.Template>
            </ProgressBar>
        </StackPanel>
        <Border Background='#F7F9FC' BorderBrush='#E3E9F1' BorderThickness='0,1,0,0' Padding='24,15'>
            <StackPanel Orientation='Horizontal' HorizontalAlignment='Right'>
                <Button Name='back' Background='White' Foreground='#253550' BorderBrush='#CDD6E3'>Cancelar</Button>
                <Button Name='action' Background='#0869B9' Foreground='White' BorderBrush='#0869B9'/>
            </StackPanel>
        </Border>
    </StackPanel>
</Window>";

    class Notice
    {
        public string kind { get; set; }
        public string title { get; set; }
        public string detail { get; set; }
        public string button { get; set; }
    }

    Window window;
    Button action, back;
    ProgressBar loader;
    string state;
    StreamWriter input;
    bool silent;

    void Show(string kind, string title, string text, string label = "")
    {
        if (silent) return;
        window.Dispatcher.Invoke(new Action(() => {
            state = kind;
            ((TextBlock)window.FindName("heading")).Text = title;
            ((TextBlock)window.FindName("detail")).Text = text;
            loader.Visibility = kind == "busy" && SystemParameters.ClientAreaAnimation ? Visibility.Visible : Visibility.Collapsed;
            loader.IsIndeterminate = kind == "busy" && SystemParameters.ClientAreaAnimation;
            back.Visibility = kind == "ask" || kind == "install" ? Visibility.Visible : Visibility.Collapsed;
            action.Content = kind == "busy" ? "Minimizar" : String.IsNullOrEmpty(label) ? "Cerrar" : label;
            // Una pulsación repetida nunca debe autorizar la compra siguiente.
            if (kind == "ask") back.Focus();
            if (kind != "busy" && window.WindowState == WindowState.Minimized)
                window.WindowState = WindowState.Normal;
        }));
    }

    void Respond(bool yes)
    {
        if (state == "ask") {
            Show("busy", yes ? "Continuando" : "Cancelando", "Espera un momento…");
            try { input.WriteLine(yes ? "yes" : "no"); }
            catch (IOException) { Show("error", "Conexión interrumpida", "Vuelve a abrir el pedido en Haro."); }
        } else if (state == "busy") window.WindowState = WindowState.Minimized;
        else if (state == "install" && yes) Begin(null);
        else window.Close();
    }

    void Begin(string uri)
    {
        Show("busy", uri == null ? "Preparando la instalación" : "Abriendo Haro Kling", "Espera un momento…");
        Task.Run(() => {
            try {
                if (uri == null) Install();
                else Run(Script, uri);
            } catch (Exception) {
                Show("error", uri == null ? "Instalación incompleta" : "No se pudo abrir el pedido",
                    uri == null ? Failed : "Reabre el pedido en Haro. Si el problema continúa, vuelve a instalar el conector.");
            }
        });
    }

    static bool Matches(string file, string expected)
    {
        if (!File.Exists(file)) return false;
        using (var stream = File.OpenRead(file))
        using (var sha = SHA256.Create())
            return BitConverter.ToString(sha.ComputeHash(stream)).Replace("-", "").Equals(expected, StringComparison.OrdinalIgnoreCase);
    }

    static void Publish(string source, string target)
    {
        if (File.Exists(target)) File.Replace(source, target, null);
        else File.Move(source, target);
    }

    bool Install()
    {
        if (!Environment.Is64BitOperatingSystem) throw new PlatformNotSupportedException();
        Directory.CreateDirectory(Home);
        bool arm = (Environment.GetEnvironmentVariable("PROCESSOR_ARCHITEW6432") ??
                    Environment.GetEnvironmentVariable("PROCESSOR_ARCHITECTURE")) == "ARM64";
        string expected = arm ? "d195496fd982b3eb399836039a4e94a110c887aa500d33ac3e4c0a4f347de096"
                              : "48d1892809ac34d21aed7b21b3fbf6d6a4273b34a6637215e02f2d8fcefcb38e";
        string pending = Path.Combine(Home, Guid.NewGuid().ToString("N"));
        string js = pending + ".cjs";
        try {
            if (!Matches(Node, expected)) {
                Show("busy", "Descargando Node.js", "Preparando el entorno privado de Haro en esta computadora.");
                ServicePointManager.SecurityProtocol = SecurityProtocolType.Tls12;
                using (var web = new WebClient())
                    web.DownloadFile("https://nodejs.org/dist/v24.24.0/win-" + (arm ? "arm64" : "x64") + "/node.exe", pending);
                if (!Matches(pending, expected)) throw new InvalidDataException();
                Publish(pending, Node);
            }
            using (var embedded = Assembly.GetExecutingAssembly().GetManifestResourceStream("connector"))
            using (var file = File.Create(js)) embedded.CopyTo(file);
            if (!Run(js, null)) return false;
            if (!String.Equals(Installed, Self, StringComparison.OrdinalIgnoreCase)) {
                File.Copy(Self, pending);
                Publish(pending, Installed);
            }
            Publish(js, Script);
            using (var protocol = Registry.CurrentUser.CreateSubKey(@"Software\Classes\harokling")) {
                protocol.SetValue("", "URL:Haro Kling");
                protocol.SetValue("URL Protocol", "");
                using (var icon = protocol.CreateSubKey("DefaultIcon")) icon.SetValue("", "\"" + Installed + "\",0");
                using (var cmd = protocol.CreateSubKey(@"shell\open\command")) cmd.SetValue("", "\"" + Installed + "\" \"%1\"");
            }
            Show("done", "Haro Kling está listo", Ready);
            return true;
        } finally {
            File.Delete(pending);
            File.Delete(js);
        }
    }

    bool Run(string script, string uri)
    {
        var start = new ProcessStartInfo(Node, "\"" + script + "\" " + (uri == null ? "preparar" : "escritorio")) {
            WorkingDirectory = Home, CreateNoWindow = true, UseShellExecute = false,
            RedirectStandardOutput = true, RedirectStandardError = true, RedirectStandardInput = true,
            StandardOutputEncoding = Encoding.UTF8
        };
        start.EnvironmentVariables.Remove("NODE_OPTIONS");
        using (var child = Process.Start(start)) {
            child.BeginErrorReadLine();
            input = child.StandardInput;
            if (uri != null) input.WriteLine(uri);
            var serializer = new JavaScriptSerializer();
            Notice last = null;
            string line;
            while ((line = child.StandardOutput.ReadLine()) != null) {
                last = serializer.Deserialize<Notice>(line);
                if (last.kind == "busy" || last.kind == "ask")
                    Show(last.kind, last.title, last.detail, last.button);
            }
            child.WaitForExit();
            if (last == null || (last.kind != "done" && last.kind != "cancel" && last.kind != "error"))
                throw new InvalidDataException();
            if (uri != null || last.kind == "error") Show(last.kind, last.title, last.detail);
            return child.ExitCode == 0 && last.kind == "done";
        }
    }

    int Start(string[] args)
    {
        silent = args.Length == 1 && args[0] == "--install";
        if (silent) {
            try { return Install() ? 0 : 1; } catch (Exception) { return 2; }
        }
        window = (Window)XamlReader.Parse(View);
        using (var logo = Assembly.GetExecutingAssembly().GetManifestResourceStream("publisher.png")) {
            ((Image)window.FindName("logo")).Source = BitmapFrame.Create(logo, BitmapCreateOptions.None, BitmapCacheOption.OnLoad);
        }
        action = (Button)window.FindName("action");
        back = (Button)window.FindName("back");
        loader = (ProgressBar)window.FindName("loader");
        action.Click += (s, e) => Respond(true);
        back.Click += (s, e) => Respond(false);
        window.Closing += (s, e) => {
            if (state == "ask" || state == "busy") { e.Cancel = true; Respond(false); }
        };
        Show("install", "Instalar en este equipo", Starting, "Instalar");
#if PREVIEW
        if (args.Length == 2 && args[0] == "--render") {
            window.ContentRendered += (s, e) => {
                SaveFrame(args[1], "instalar");
                using (var responses = new MemoryStream()) {
                    input = new StreamWriter(responses, new UTF8Encoding(false)) { AutoFlush = true };
                    Show("ask", "Video del auto #72", "Kling 4.5 Preview  ·  9 s finales  ·  480p  ·  Horizontal\nSe usarán créditos de tu cuenta de Kling.", "Generar video");
                    SaveFrame(args[1], "confirmar");
                    back.RaiseEvent(new RoutedEventArgs(Button.ClickEvent));
                    Show("cancel", "Pedido cancelado", "Cancelado sin gastar créditos.");
                    SaveFrame(args[1], "cancelar");
                    Show("ask", "Video del auto #72", "Se usarán créditos de tu cuenta de Kling.", "Generar video");
                    action.RaiseEvent(new RoutedEventArgs(Button.ClickEvent));
                    if (Encoding.UTF8.GetString(responses.ToArray()) != "no\r\nyes\r\n") throw new InvalidOperationException();
                }
                Show("busy", "Generando el video", "Puedes minimizar esta ventana. Te avisaremos cuando el video esté en la galería.");
                SaveFrame(args[1], "progreso");
                action.RaiseEvent(new RoutedEventArgs(Button.ClickEvent));
                if (window.WindowState != WindowState.Minimized) throw new InvalidOperationException();
                Show("done", "Video guardado", "Ya puedes ver el video en la galería del auto #72.");
                if (window.WindowState != WindowState.Normal) throw new InvalidOperationException();
                SaveFrame(args[1], "guardado");
                Show("done", "Haro Kling está listo", Ready);
                SaveFrame(args[1], "listo");
                window.Close();
            };
        } else
#endif
        if (args.Length != 0) {
            if (args.Length == 1 && args[0].StartsWith("harokling://video/", StringComparison.Ordinal) &&
                args[0].Length < 180 && args[0].IndexOfAny(new char[]{'\r','\n'}) < 0)
                Begin(args[0]);
            else Show("error", "Enlace no válido", "Abre el pedido desde la ficha del auto en Haro.");
        }
        window.ShowDialog();
        return 0;
    }

#if PREVIEW
    void SaveFrame(string folder, string name)
    {
        var content = (FrameworkElement)window.Content;
        window.UpdateLayout();
        var bmp = new RenderTargetBitmap((int)content.ActualWidth, (int)content.ActualHeight, 96, 96, System.Windows.Media.PixelFormats.Pbgra32);
        bmp.Render(content);
        var png = new PngBitmapEncoder();
        png.Frames.Add(BitmapFrame.Create(bmp));
        using (var output = File.Create(Path.Combine(folder, name + ".png"))) png.Save(output);
    }
#endif
    [STAThread]
    static int Main(string[] args) { return new HaroKling().Start(args); }
}
