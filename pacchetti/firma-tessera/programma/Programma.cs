// Firma dei documenti di un sito con la propria tessera. Licenza AGPL v3 o successive.
using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Linq;
using System.Net;
using System.Reflection;
using System.Security.Cryptography.X509Certificates;
using System.Text;
using System.Threading.Tasks;
using System.Web.Script.Serialization;
using System.Windows.Forms;
using Microsoft.Win32;

[assembly: AssemblyTitle(FirmaTessera.Marchio.Nome)]
[assembly: AssemblyProduct(FirmaTessera.Marchio.Nome)]
[assembly: AssemblyVersion("1.0.1.0")]

namespace FirmaTessera
{
    static class Programma
    {
        public static readonly string Cartella = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), Marchio.Schema);
        public static readonly string Temporanea = Path.Combine(Path.GetTempPath(), Marchio.Schema);
        const string Chiave = @"Software\Classes\" + Marchio.Schema;

        [STAThread]
        static void Main(string[] arg)
        {
            ServicePointManager.SecurityProtocol = SecurityProtocolType.Tls12;
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            try
            {
                if (arg.Length == 0) { Installa(); return; }
                if (arg[0] == "--disinstalla") { Disinstalla(); return; }
                Server s = new Server(arg[0]);
                if (!Conosciuto(s.Sito)) return;
                Application.Run(new Finestra(s));
                Pulisci();
            }
            catch (Exception e) { Errore(e.Message); }
        }

        public static void Errore(string t) { MessageBox.Show(t, Marchio.Nome, MessageBoxButtons.OK, MessageBoxIcon.Warning); }

        static void Installa()
        {
            if (MessageBox.Show("Questo programma firma con la tua tessera i documenti dei siti che scegli tu.\n\nPremi OK per installarlo solo per il tuo utente, senza permessi di amministratore.", "Installa " + Marchio.Nome, MessageBoxButtons.OKCancel, MessageBoxIcon.Information) != DialogResult.OK) return;
            string exe = Path.Combine(Cartella, Marchio.Schema + ".exe"), io = Application.ExecutablePath;
            Directory.CreateDirectory(Cartella);
            if (!string.Equals(io, exe, StringComparison.OrdinalIgnoreCase)) File.Copy(io, exe, true);
            using (RegistryKey k = Registry.CurrentUser.CreateSubKey(Chiave))
            {
                k.SetValue("", "URL:" + Marchio.Nome);
                k.SetValue("URL Protocol", "");
                using (RegistryKey c = k.CreateSubKey(@"shell\open\command")) c.SetValue("", "\"" + exe + "\" \"%1\"");
            }
            MessageBox.Show("Installato. Torna sul sito e premi \"Apri il programma di firma\".", Marchio.Nome, MessageBoxButtons.OK, MessageBoxIcon.Information);
        }

        static void Disinstalla()
        {
            Registry.CurrentUser.DeleteSubKeyTree(Chiave, false);
            File.Delete(Path.Combine(Cartella, "siti.txt"));
            MessageBox.Show("I siti non possono più aprire il programma. Per finire cancella la cartella\n\n" + Cartella, Marchio.Nome, MessageBoxButtons.OK, MessageBoxIcon.Information);
        }

        /// <summary>Toglie le copie dei documenti aperti per leggerli; quelle ancora aperte si tolgono la volta dopo.</summary>
        static void Pulisci()
        {
            if (!Directory.Exists(Temporanea)) return;
            foreach (string f in Directory.GetFiles(Temporanea))
            {
                try { File.Delete(f); } catch (IOException) { } catch (UnauthorizedAccessException) { }
            }
        }

        /// <summary>Un sito qualsiasi potrebbe aprire il programma: la prima volta si conferma che è quello giusto.</summary>
        static bool Conosciuto(string sito)
        {
            string file = Path.Combine(Cartella, "siti.txt");
            if (File.Exists(file) && File.ReadAllLines(file).Contains(sito)) return true;
            if (MessageBox.Show("Il sito\n\n" + sito + "\n\nchiede di farti firmare dei documenti. È il sito da cui hai premuto \"Apri il programma di firma\"?", "Primo collegamento", MessageBoxButtons.YesNo, MessageBoxIcon.Question, MessageBoxDefaultButton.Button2) != DialogResult.Yes) return false;
            Directory.CreateDirectory(Cartella);
            File.AppendAllText(file, sito + Environment.NewLine);
            return true;
        }
    }

    class Voce
    {
        public string Id, Nome, Titolo, Dettaglio; public byte[] File; public bool Firmato;
    }

    /// <summary>Dialogo con il server: si collega solo al sito che ha aperto il programma, con un codice che scade.</summary>
    class Server
    {
        readonly Uri indirizzo; readonly string codice;
        public string Servizio, Persona, Fiscale;
        public List<Voce> Documenti = new List<Voce>();

        /// <summary>Sito a cui ci si collega davvero. I nomi con lettere di altri alfabeti si mostrano in codice (xn--), così non si confondono.</summary>
        public string Sito { get { return indirizzo.Scheme + "://" + (indirizzo.HostNameType == UriHostNameType.Dns ? indirizzo.IdnHost : indirizzo.Host) + (indirizzo.IsDefaultPort ? "" : ":" + indirizzo.Port); } }

        public Server(string collegamento)
        {
            Dictionary<string, string> q = new Dictionary<string, string>();
            int p = collegamento.IndexOf('?');
            if (!collegamento.StartsWith(Marchio.Schema + ":", StringComparison.OrdinalIgnoreCase) || p < 0) throw new Exception("Collegamento non riconosciuto: riparti dal sito.");
            foreach (string v in collegamento.Substring(p + 1).Split('&'))
            {
                string[] x = v.Split(new[] { '=' }, 2);
                if (x.Length == 2) q[x[0]] = Uri.UnescapeDataString(x[1].Replace("+", " "));
            }
            if (!q.ContainsKey("u") || !q.ContainsKey("c") || !Uri.TryCreate(q["u"], UriKind.Absolute, out indirizzo)) throw new Exception("Collegamento non riconosciuto: riparti dal sito.");
            if (indirizzo.Scheme != "https" && !(indirizzo.Scheme == "http" && indirizzo.IsLoopback)) throw new Exception("Il sito deve usare un collegamento protetto (https).");
            if (indirizzo.UserInfo != "" || indirizzo.Host == "") throw new Exception("Collegamento non riconosciuto: riparti dal sito.");
            codice = q["c"];
        }

        byte[] Chiama(string dove, byte[] manda, out string formato)
        {
            HttpWebRequest r = (HttpWebRequest)WebRequest.Create(indirizzo.AbsoluteUri.TrimEnd('/') + dove);
            r.AllowAutoRedirect = false;
            r.Accept = "application/json";
            r.Timeout = 120000;
            r.Headers["X-Firma-Protocollo"] = Marchio.Protocollo.ToString();
            r.Headers["Authorization"] = "Bearer " + codice;
            try
            {
                if (manda != null)
                {
                    r.Method = "POST";
                    r.ContentType = "application/octet-stream";
                    using (Stream s = r.GetRequestStream()) s.Write(manda, 0, manda.Length);
                }
                using (HttpWebResponse x = (HttpWebResponse)r.GetResponse())
                {
                    if (x.StatusCode != HttpStatusCode.OK) throw new Exception("Il sito ha risposto in modo inatteso.");
                    formato = x.Headers["X-Formato"];
                    return Leggi(x, dove == "" ? 2 : 200);
                }
            }
            catch (WebException e)
            {
                if (e.Response == null) throw new Exception("Non riesco a collegarmi al sito.");
                string t;
                try
                {
                    t = Encoding.UTF8.GetString(Leggi(e.Response, 1));
                    Dictionary<string, object> d = new JavaScriptSerializer().Deserialize<Dictionary<string, object>>(t);
                    object m;
                    if (d.TryGetValue("messaggio", out m) || d.TryGetValue("message", out m)) t = Convert.ToString(m);
                }
                catch (Exception) { t = "Il sito ha risposto con un errore."; }
                throw new Exception(t.Length > 500 ? t.Substring(0, 500) : t);
            }
        }

        /// <summary>Oltre la misura massima, in MB, la risposta si rifiuta senza riempire la memoria.</summary>
        static byte[] Leggi(WebResponse r, int massimo)
        {
            using (Stream s = r.GetResponseStream()) using (MemoryStream m = new MemoryStream())
            {
                byte[] b = new byte[81920];
                for (int n; (n = s.Read(b, 0, b.Length)) > 0; m.Write(b, 0, n))
                    if (m.Length + n > massimo * 1048576L) throw new Exception("Il sito ha mandato troppi dati.");
                return m.ToArray();
            }
        }

        public void Elenco()
        {
            string f;
            Dictionary<string, object> d = new JavaScriptSerializer { MaxJsonLength = int.MaxValue }.Deserialize<Dictionary<string, object>>(Encoding.UTF8.GetString(Chiama("", null, out f)));
            Servizio = Testo(d, "servizio"); Persona = Testo(d, "persona"); Fiscale = Testo(d, "fiscale").ToUpperInvariant();
            foreach (Dictionary<string, object> x in ((System.Collections.IEnumerable)d["documenti"]).Cast<Dictionary<string, object>>())
                Documenti.Add(new Voce { Id = Uri.EscapeDataString(Testo(x, "id")), Nome = Testo(x, "nome"), Titolo = Testo(x, "titolo"), Dettaglio = Testo(x, "dettaglio") });
        }

        static string Testo(Dictionary<string, object> d, string voce) { object v; return d.TryGetValue(voce, out v) ? Convert.ToString(v) : ""; }

        public void Scarica(Voce v) { string f; if (v.File == null) v.File = Chiama("/" + v.Id, null, out f); }

        public void Firma(Voce v, Tessera t)
        {
            Scarica(v);
            string f;
            // Il server aggiunge in fondo il campo firma con il nome del certificato: il documento deve restare quello che si può aprire.
            byte[] pronto = Chiama("/" + v.Id + "/prepara", t.Certificato.RawData, out f);
            bool pdf = f == "pades";
            if (pdf && !(v.File.Length > 4 && Encoding.ASCII.GetString(v.File, 0, 4) == "%PDF")) throw new Exception("Il documento non è un PDF: riparti dal sito.");
            if (pronto.Length < v.File.Length || (!pdf && pronto.Length != v.File.Length) || !v.File.SequenceEqual(pronto.Take(v.File.Length))) throw new Exception("Il documento è cambiato: riparti dal sito.");
            Chiama("/" + v.Id, Cms.Firma(pdf ? Cms.DaFirmare(pronto) : pronto, t, !pdf), out f);
            v.Firmato = true;
        }
    }

    class Finestra : Form
    {
        readonly Server server;
        readonly Label titolo = new Label(), chi = new Label(), stato = new Label();
        readonly ListView elenco = new ListView();
        readonly Button apri = new Button(), firma = new Button();

        public Finestra(Server s)
        {
            server = s;
            Text = Marchio.Nome;
            Font = new Font("Segoe UI", 10);
            AutoScaleDimensions = new SizeF(96, 96);
            AutoScaleMode = AutoScaleMode.Dpi;
            ClientSize = new Size(760, 480);
            MinimumSize = new Size(560, 380);
            StartPosition = FormStartPosition.CenterScreen;
            BackColor = Color.White;
            TableLayoutPanel g = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 1, RowCount = 5, Padding = new Padding(20) };
            g.RowStyles.Add(new RowStyle(SizeType.AutoSize)); g.RowStyles.Add(new RowStyle(SizeType.AutoSize)); g.RowStyles.Add(new RowStyle(SizeType.Percent, 100)); g.RowStyles.Add(new RowStyle(SizeType.AutoSize)); g.RowStyles.Add(new RowStyle(SizeType.AutoSize));
            titolo.AutoSize = chi.AutoSize = stato.AutoSize = true;
            titolo.Font = new Font("Segoe UI Semibold", 15);
            titolo.ForeColor = Color.FromArgb(0, 102, 204);
            titolo.Text = "Collegamento in corso";
            chi.ForeColor = Color.FromArgb(69, 91, 113);
            chi.Margin = new Padding(3, 0, 3, 12);
            elenco.Dock = DockStyle.Fill; elenco.View = View.Details; elenco.CheckBoxes = true; elenco.FullRowSelect = true; elenco.HeaderStyle = ColumnHeaderStyle.Nonclickable;
            elenco.Columns.Add("Documento", 440); elenco.Columns.Add("Riferimento", 130); elenco.Columns.Add("Stato", 130);
            elenco.DoubleClick += delegate { Apri(); };
            elenco.Resize += delegate { elenco.Columns[0].Width = Math.Max(150, elenco.ClientSize.Width - elenco.Columns[1].Width - elenco.Columns[2].Width - 4); };
            stato.Margin = new Padding(3, 10, 3, 10);
            FlowLayoutPanel b = new FlowLayoutPanel { AutoSize = true, Dock = DockStyle.Fill, FlowDirection = FlowDirection.RightToLeft };
            Pulsante(firma, "Firma i documenti scelti", true); Pulsante(apri, "Apri il documento", false);
            firma.Click += delegate { Firma(); }; apri.Click += delegate { Apri(); };
            b.Controls.Add(firma); b.Controls.Add(apri);
            g.Controls.Add(titolo); g.Controls.Add(chi); g.Controls.Add(elenco); g.Controls.Add(stato); g.Controls.Add(b);
            Controls.Add(g);
            Shown += delegate { Fai(() => server.Elenco(), Mostra); };
        }

        static void Pulsante(Button b, string t, bool primo)
        {
            b.Text = t; b.AutoSize = true; b.Padding = new Padding(12, 6, 12, 6); b.FlatStyle = FlatStyle.Flat; b.Enabled = false;
            b.FlatAppearance.BorderColor = Color.FromArgb(0, 102, 204);
            b.BackColor = primo ? Color.FromArgb(0, 102, 204) : Color.White;
            b.ForeColor = primo ? Color.White : Color.FromArgb(0, 102, 204);
        }

        /// <summary>Lavoro fuori dalla finestra, che così resta viva.</summary>
        void Fai(Action lavoro, Action poi)
        {
            Occupata(true);
            Task.Factory.StartNew(lavoro).ContinueWith(t =>
            {
                Occupata(false);
                if (t.Exception != null) { stato.Text = ""; Programma.Errore(t.Exception.GetBaseException().Message); }
                else poi();
            }, TaskScheduler.FromCurrentSynchronizationContext());
        }

        void Occupata(bool si) { UseWaitCursor = si; firma.Enabled = apri.Enabled = elenco.Enabled = !si && server.Documenti.Any(v => !v.Firmato); }

        void Mostra()
        {
            titolo.Text = server.Servizio;
            chi.Text = server.Persona + "  |  " + server.Sito;
            foreach (Voce v in server.Documenti) elenco.Items.Add(new ListViewItem(new[] { v.Titolo, v.Dettaglio, "Da firmare" }) { Tag = v, Checked = true });
            stato.Text = server.Documenti.Count == 0 ? "Nessun documento da firmare." : "Apri i documenti che vuoi leggere, poi firma quelli con la spunta.";
        }

        void Apri()
        {
            if (elenco.SelectedItems.Count == 0) { stato.Text = "Scegli un documento dall'elenco."; return; }
            Voce v = (Voce)elenco.SelectedItems[0].Tag;
            Fai(() => server.Scarica(v), () =>
            {
                string ext = Path.GetExtension(v.Nome).ToLowerInvariant();
                if (!new[] { ".pdf", ".txt", ".png", ".jpg", ".jpeg" }.Contains(ext))
                {
                    using (SaveFileDialog s = new SaveFileDialog { FileName = string.Join("-", v.Nome.Split(Path.GetInvalidFileNameChars())) }) if (s.ShowDialog(this) == DialogResult.OK) File.WriteAllBytes(s.FileName, v.File);
                    return;
                }
                Directory.CreateDirectory(Programma.Temporanea);
                string f = Path.Combine(Programma.Temporanea, Guid.NewGuid().ToString("N") + ext);
                File.WriteAllBytes(f, v.File);
                Process.Start(f);
            });
        }

        void Firma()
        {
            List<ListViewItem> scelti = elenco.CheckedItems.Cast<ListViewItem>().Where(i => !((Voce)i.Tag).Firmato).ToList();
            if (scelti.Count == 0) { stato.Text = "Metti la spunta su almeno un documento."; return; }
            stato.Text = "Leggo la tessera";
            List<Tessera> tutte = null; string problema = null;
            Fai(() => tutte = Tessera.Cerca(server.Fiscale, out problema), () =>
            {
                List<Tessera> mie = tutte.Where(x => Tessera.Di(x, server.Fiscale)).ToList();
                if (mie.Count == 0)
                {
                    stato.Text = "";
                    Programma.Errore(tutte.Count > 0 ? "La tessera è di un'altra persona: il suo codice fiscale non è quello dell'account sul sito." : "Non trovo un certificato di firma. Controlla che la tessera sia nel lettore e che contenga la firma digitale, non solo l'accesso." + (problema == null ? "" : "\n\n" + problema));
                    return;
                }
                Tessera t = mie.Count == 1 ? mie[0] : Scegli(mie);
                if (t == null) { stato.Text = "Firma annullata."; return; }
                string pin = null;
                if (t.ChiedePin && (pin = Pin(t, scelti.Count)) == null) { stato.Text = "Firma annullata."; return; }
                Esegui(t, pin, scelti);
            });
        }

        /// <summary>Con più certificati adatti decide chi firma.</summary>
        Tessera Scegli(List<Tessera> quali)
        {
            X509Certificate2Collection c = new X509Certificate2Collection(quali.Select(t => t.Certificato).ToArray());
            c = X509Certificate2UI.SelectFromCollection(c, Marchio.Nome, "Con quale certificato vuoi firmare?", X509SelectionFlag.SingleSelection, Handle);
            return c.Count == 0 ? null : quali.First(t => t.Certificato.Thumbprint == c[0].Thumbprint);
        }

        void Esegui(Tessera t, string pin, List<ListViewItem> scelti)
        {
            int fatti = 0;
            Fai(() =>
            {
                try
                {
                    t.Apri(pin);
                    foreach (ListViewItem i in scelti)
                    {
                        Invoke((Action)(() => { i.SubItems[2].Text = "Firma in corso"; stato.Text = "Documento " + (fatti + 1) + " di " + scelti.Count; }));
                        try { server.Firma((Voce)i.Tag, t); }
                        catch (Exception) { Invoke((Action)(() => i.SubItems[2].Text = "Non firmato")); throw; }
                        fatti++;
                        Invoke((Action)(() => { i.SubItems[2].Text = "Firmato"; i.Checked = false; }));
                    }
                }
                finally { t.Dispose(); }
            }, () => stato.Text = fatti == 1 ? "Documento firmato. Puoi chiudere il programma." : fatti + " documenti firmati. Puoi chiudere il programma.");
        }

        /// <summary>Il PIN va solo alla tessera: non si salva e non si invia.</summary>
        string Pin(Tessera t, int quanti)
        {
            using (Form f = new Form { Text = "PIN della tessera", Font = Font, FormBorderStyle = FormBorderStyle.FixedDialog, MaximizeBox = false, MinimizeBox = false, ShowInTaskbar = false, StartPosition = FormStartPosition.CenterParent, AutoSize = true, AutoSizeMode = AutoSizeMode.GrowAndShrink, BackColor = Color.White, Padding = new Padding(16) })
            {
                FlowLayoutPanel p = new FlowLayoutPanel { FlowDirection = FlowDirection.TopDown, AutoSize = true, Dock = DockStyle.Fill, WrapContents = false };
                p.Controls.Add(new Label { AutoSize = true, MaximumSize = new Size(420, 0), Text = t.Nome + "\nStai per firmare " + (quanti == 1 ? "1 documento." : quanti + " documenti.") });
                if (t.Avviso != null) p.Controls.Add(new Label { AutoSize = true, MaximumSize = new Size(420, 0), ForeColor = Color.FromArgb(204, 51, 77), Text = t.Avviso });
                p.Controls.Add(new Label { AutoSize = true, Text = "PIN di firma", Margin = new Padding(3, 12, 3, 3) });
                TextBox x = new TextBox { UseSystemPasswordChar = true, Width = 260, MaxLength = 32 };
                p.Controls.Add(x);
                Button ok = new Button { DialogResult = DialogResult.OK, Margin = new Padding(3, 14, 3, 3) };
                Pulsante(ok, "Firma", true); ok.Enabled = true;
                p.Controls.Add(ok);
                f.Controls.Add(p); f.AcceptButton = ok;
                return f.ShowDialog(this) == DialogResult.OK && x.Text.Length > 0 ? x.Text : null;
            }
        }
    }
}
