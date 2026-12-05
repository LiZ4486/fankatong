using System;
using System.Diagnostics;
using System.IO;
using System.IO.Compression;
using System.Net;
using System.Net.Sockets;
using System.Reflection;
using System.Threading;
using System.Windows.Forms;

internal static class Launcher
{
    private static void Browse(string url)
    {
        Process.Start(new ProcessStartInfo(url) { UseShellExecute = true });
    }

    [STAThread]
    private static void Main(string[] args)
    {
        Application.EnableVisualStyles();
        string work = Path.Combine(Path.GetTempPath(), "Fankatong-" + Guid.NewGuid().ToString("N"));
        Process php = null;
        try
        {
            Directory.CreateDirectory(work);
            using (Stream stream = Assembly.GetExecutingAssembly().GetManifestResourceStream("site.zip"))
            using (ZipArchive archive = new ZipArchive(stream))
                archive.ExtractToDirectory(work);
            string data = Environment.GetEnvironmentVariable("FANKATONG_DATA_DIR") ?? Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "Fankatong");
            Directory.CreateDirectory(data);
            var listener = new TcpListener(IPAddress.Loopback, 0);
            listener.Start();
            int port = ((IPEndPoint)listener.LocalEndpoint).Port;
            listener.Stop();
            string address = "127.0.0.1:" + port;
            string url = "http://" + address + "/";
            var start = new ProcessStartInfo(Path.Combine(work, "runtime", "php.exe"),
                "-n -d extension_dir=runtime/ext -d extension=mbstring -d extension=pdo_sqlite -S " + address + " -t xkt");
            start.WorkingDirectory = work;
            start.UseShellExecute = false;
            start.CreateNoWindow = true;
            start.EnvironmentVariables["CARD_DB_PATH"] = Path.Combine(data, "campus_card.sqlite3");
            start.EnvironmentVariables["CARD_PRIVATE_DIR"] = Path.Combine(work, "xkt-data");
            start.EnvironmentVariables["CARD_NO_DEMO"] = "0";
            start.EnvironmentVariables.Remove("CARD_PUBLIC_ORIGIN");
            start.EnvironmentVariables.Remove("CARD_ADMIN_PASSWORD");
            php = Process.Start(start);
            bool ready = false;
            var deadline = Stopwatch.StartNew();
            while (deadline.Elapsed.TotalSeconds < 35 && !php.HasExited)
            {
                try
                {
                    var probe = (HttpWebRequest)WebRequest.Create(url + "api.php?route=/api/session");
                    probe.Proxy = null;
                    probe.Timeout = 6000;
                    using (var response = probe.GetResponse())
                    using (var reader = new StreamReader(response.GetResponseStream()))
                        ready = reader.ReadToEnd().Contains("\"user\":");
                    if (ready) break;
                }
                catch (WebException) {}
                Thread.Sleep(200);
            }
            if (!ready) throw new InvalidOperationException("本地 PHP 服务未就绪。请检查 Microsoft Visual C++ 2015–2022 或更新的 x64 运行库，以及本地数据目录的写入权限。");
            using (var window = new Form())
            {
                window.Text = "饭卡通 · 本地服务";
                window.StartPosition = FormStartPosition.CenterScreen;
                window.ClientSize = new System.Drawing.Size(440, 135);
                window.FormBorderStyle = FormBorderStyle.FixedDialog;
                window.MaximizeBox = false;
                var info = new Label { Left = 16, Top = 16, Width = 410, Height = 44,
                    Text = "本机地址  " + url + "\r\n关闭此窗口即可停止服务。申请记录会保存在本机。" };
                var student = new Button { Left = 16, Top = 76, Width = 118, Height = 35, Text = "打开学生端" };
                var admin = new Button { Left = 150, Top = 76, Width = 118, Height = 35, Text = "打开管理后台" };
                student.Click += delegate { Browse(url); };
                admin.Click += delegate { Browse(url + "admin/"); };
                window.Controls.AddRange(new Control[] { info, student, admin });
                if (Array.IndexOf(args, "--no-browser") < 0)
                    window.Shown += delegate { Browse(url); };
                Application.Run(window);
            }
        }
        catch (Exception e) { MessageBox.Show(e.Message, "饭卡通启动失败", MessageBoxButtons.OK, MessageBoxIcon.Error); }
        finally
        {
            if (php != null)
            {
                if (!php.HasExited) { php.Kill(); php.WaitForExit(); }
                php.Dispose();
            }
            if (Directory.Exists(work)) Directory.Delete(work, true);
        }
    }
}
