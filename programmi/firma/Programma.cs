// Firma dei documenti del registro elettronico con la propria tessera. Licenza AGPL v3.
using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Linq;
using System.Net;
using System.Reflection;
using System.Text;
using System.Threading.Tasks;
using System.Web.Script.Serialization;
using System.Windows.Forms;
using Microsoft.Win32;

[assembly: AssemblyTitle("Firma del registro elettronico")]
[assembly: AssemblyProduct("Registro elettronico")]
[assembly: AssemblyVersion("2.0.0.0")]

namespace FirmaRegistro
{
    static class Programma
    {
        public static readonly string Cartella = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "FirmaRegistro");

        [STAThread]
        static void Main(string[] arg)
        {
            ServicePointManager.SecurityProtocol = SecurityProtocolType.Tls12;
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            try
            {
                if (arg.Length == 0) { Installa(); return; }
                Registro r = new Registro(arg[0]);
                if (!Conosciuto(r.Sito)) return;
                Application.Run(new Finestra(r));
            }
            catch (Exception e) { Errore(e.Message); }
        }

        public static void Errore(string t) { MessageBox.Show(t, "Firma del registro", MessageBoxButtons.OK, MessageBoxIcon.Warning); }

        static void Installa()
        {
            if (MessageBox.Show("Questo programma firma i documenti del registro con la tua tessera.\n\nPremi OK per installarlo solo per il tuo utente, senza permessi di amministratore.", "Installa Firma del registro", MessageBoxButtons.OKCancel, MessageBoxIcon.Information) != DialogResult.OK) return;
            string exe = Path.Combine(Cartella, "FirmaRegistro.exe"), io = Application.ExecutablePath;
            Directory.CreateDirectory(Cartella);
            if (!string.Equals(io, exe, StringComparison.OrdinalIgnoreCase)) File.Copy(io, exe, true);
            using (RegistryKey k = Registry.CurrentUser.CreateSubKey(@"Software\Classes\registro-firma"))
            {
                k.SetValue("", "URL:Firma del registro elettronico");
                k.SetValue("URL Protocol", "");
                using (RegistryKey c = k.CreateSubKey(@"shell\open\command")) c.SetValue("", "\"" + exe + "\" \"%1\"");
            }
            MessageBox.Show("Installato. Torna nel registro e premi \"Apri il programma di firma\".", "Firma del registro", MessageBoxButtons.OK, MessageBoxIcon.Information);
        }

        /// <summary>Un sito qualsiasi potrebbe aprire il programma: la prima volta si conferma che è la propria scuola.</summary>
        static bool Conosciuto(string sito)
        {
            string file = Path.Combine(Cartella, "registri.txt");
            if (File.Exists(file) && File.ReadAllLines(file).Contains(sito)) return true;
            if (MessageBox.Show("Il sito\n\n" + sito + "\n\nchiede di farti firmare dei documenti. È il registro della tua scuola?", "Primo collegamento", MessageBoxButtons.YesNo, MessageBoxIcon.Question, MessageBoxDefaultButton.Button2) != DialogResult.Yes) return false;
            Directory.CreateDirectory(Cartella);
            File.AppendAllText(file, sito + Environment.NewLine);
            return true;
        }
    }

    class Voce
    {
        public int Id; public string Nome, Protocollo, Oggetto; public byte[] File; public bool Firmato;
    }

    /// <summary>Dialogo con il registro: si collega solo al sito che ha aperto il programma, con un codice che scade.</summary>
    class Registro
    {
        readonly Uri indirizzo; readonly string codice;
        public string Scuola, Persona, Fiscale;
        public List<Voce> Documenti = new List<Voce>();

        public string Sito { get { return indirizzo.GetLeftPart(UriPartial.Authority); } }

        public Registro(string collegamento)
        {
            Dictionary<string, string> q = new Dictionary<string, string>();
            int p = collegamento.IndexOf('?');
            if (!collegamento.StartsWith("registro-firma:") || p < 0) throw new Exception("Collegamento non riconosciuto: riparti dal registro.");
            foreach (string v in collegamento.Substring(p + 1).Split('&'))
            {
                string[] x = v.Split(new[] { '=' }, 2);
                if (x.Length == 2) q[x[0]] = Uri.UnescapeDataString(x[1].Replace("+", " "));
            }
            if (!q.ContainsKey("u") || !q.ContainsKey("c") || !Uri.TryCreate(q["u"], UriKind.Absolute, out indirizzo)) throw new Exception("Collegamento non riconosciuto: riparti dal registro.");
            if (indirizzo.Scheme != "https" && !(indirizzo.Scheme == "http" && indirizzo.IsLoopback)) throw new Exception("Il registro deve usare un collegamento protetto (https).");
            codice = q["c"];
        }

        byte[] Chiama(string dove, byte[] manda, out string formato)
        {
            HttpWebRequest r = (HttpWebRequest)WebRequest.Create(indirizzo.AbsoluteUri.TrimEnd('/') + dove);
            r.AllowAutoRedirect = false;
            r.Accept = "application/json";
            r.Timeout = 60000;
            r.Headers["X-Programma"] = "2";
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
                    if (x.StatusCode != HttpStatusCode.OK) throw new Exception("Il registro ha risposto in modo inatteso.");
                    formato = x.Headers["X-Formato"];
                    return Leggi(x);
                }
            }
            catch (WebException e)
            {
                if (e.Response == null) throw new Exception("Non riesco a collegarmi al registro.");
                string t = Encoding.UTF8.GetString(Leggi(e.Response));
                try
                {
                    Dictionary<string, object> d = new JavaScriptSerializer().Deserialize<Dictionary<string, object>>(t);
                    object m;
                    if (d.TryGetValue("messaggio", out m) || d.TryGetValue("message", out m)) t = Convert.ToString(m);
                }
                catch (Exception) { t = "Il registro ha risposto con un errore."; }
                throw new Exception(t);
            }
        }

        static byte[] Leggi(WebResponse r)
        {
            using (Stream s = r.GetResponseStream()) using (MemoryStream m = new MemoryStream()) { s.CopyTo(m); return m.ToArray(); }
        }

        public void Elenco()
        {
            string f;
            Dictionary<string, object> d = new JavaScriptSerializer { MaxJsonLength = int.MaxValue }.Deserialize<Dictionary<string, object>>(Encoding.UTF8.GetString(Chiama("", null, out f)));
            Scuola = Convert.ToString(d["scuola"]); Persona = Convert.ToString(d["persona"]); Fiscale = Convert.ToString(d["fiscale"]).ToUpperInvariant();
            foreach (Dictionary<string, object> x in ((System.Collections.IEnumerable)d["documenti"]).Cast<Dictionary<string, object>>())
                Documenti.Add(new Voce { Id = Convert.ToInt32(x["id"]), Nome = Convert.ToString(x["nome"]), Protocollo = Convert.ToString(x["protocollo"]), Oggetto = Convert.ToString(x["oggetto"]) });
        }

        public void Scarica(Voce v) { string f; if (v.File == null) v.File = Chiama("/" + v.Id, null, out f); }

        public void Firma(Voce v, Tessera t)
        {
            Scarica(v);
            string f;
            // Il registro aggiunge in fondo il campo firma con il nome del certificato: il documento deve restare quello che si può aprire.
            byte[] pronto = Chiama("/" + v.Id + "/prepara", t.Certificato.RawData, out f);
            bool pdf = f == "pades";
            if (pronto.Length < v.File.Length || (!pdf && pronto.Length != v.File.Length) || !v.File.SequenceEqual(pronto.Take(v.File.Length))) throw new Exception("Il documento è cambiato: riparti dal registro.");
            Chiama("/" + v.Id, Cms.Firma(pdf ? Cms.DaFirmare(pronto) : pronto, t, !pdf), out f);
            v.Firmato = true;
        }
    }

    class Finestra : Form
    {
        readonly Registro registro;
        readonly Label titolo = new Label(), chi = new Label(), stato = new Label();
        readonly ListView elenco = new ListView();
        readonly Button apri = new Button(), firma = new Button();

        public Finestra(Registro r)
        {
            registro = r;
            Text = "Firma del registro elettronico";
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
            elenco.Columns.Add("Documento", 440); elenco.Columns.Add("Protocollo", 130); elenco.Columns.Add("Stato", 130);
            elenco.DoubleClick += delegate { Apri(); };
            elenco.Resize += delegate { elenco.Columns[0].Width = Math.Max(150, elenco.ClientSize.Width - elenco.Columns[1].Width - elenco.Columns[2].Width - 4); };
            stato.Margin = new Padding(3, 10, 3, 10);
            FlowLayoutPanel b = new FlowLayoutPanel { AutoSize = true, Dock = DockStyle.Fill, FlowDirection = FlowDirection.RightToLeft };
            Pulsante(firma, "Firma i documenti scelti", true); Pulsante(apri, "Apri il documento", false);
            firma.Click += delegate { Firma(); }; apri.Click += delegate { Apri(); };
            b.Controls.Add(firma); b.Controls.Add(apri);
            g.Controls.Add(titolo); g.Controls.Add(chi); g.Controls.Add(elenco); g.Controls.Add(stato); g.Controls.Add(b);
            Controls.Add(g);
            Shown += delegate { Fai(() => registro.Elenco(), Mostra); };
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

        void Occupata(bool si) { UseWaitCursor = si; firma.Enabled = apri.Enabled = elenco.Enabled = !si && registro.Documenti.Any(v => !v.Firmato); }

        void Mostra()
        {
            titolo.Text = registro.Scuola;
            chi.Text = registro.Persona + "  |  " + registro.Sito;
            foreach (Voce v in registro.Documenti) elenco.Items.Add(new ListViewItem(new[] { v.Oggetto, v.Protocollo, "Da firmare" }) { Tag = v, Checked = true });
            stato.Text = registro.Documenti.Count == 0 ? "Nessun documento da firmare." : "Apri i documenti che vuoi leggere, poi firma quelli con la spunta.";
        }

        void Apri()
        {
            if (elenco.SelectedItems.Count == 0) { stato.Text = "Scegli un documento dall'elenco."; return; }
            Voce v = (Voce)elenco.SelectedItems[0].Tag;
            Fai(() => registro.Scarica(v), () =>
            {
                string ext = Path.GetExtension(v.Nome).ToLowerInvariant();
                if (!new[] { ".pdf", ".txt", ".png", ".jpg", ".jpeg" }.Contains(ext))
                {
                    using (SaveFileDialog s = new SaveFileDialog { FileName = string.Join("-", v.Nome.Split(Path.GetInvalidFileNameChars())) }) if (s.ShowDialog(this) == DialogResult.OK) File.WriteAllBytes(s.FileName, v.File);
                    return;
                }
                string d = Path.Combine(Path.GetTempPath(), "FirmaRegistro");
                Directory.CreateDirectory(d);
                string f = Path.Combine(d, Guid.NewGuid().ToString("N") + ext);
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
            Fai(() => tutte = Tessera.Cerca(out problema), () =>
            {
                Tessera t = tutte.FirstOrDefault(x => Tessera.Fiscale(x.Certificato) == registro.Fiscale);
                if (t == null)
                {
                    stato.Text = "";
                    Programma.Errore(tutte.Count > 0 ? "La tessera è di un'altra persona: il suo codice fiscale non è quello dell'account." : "Non trovo un certificato di firma. Controlla che la tessera sia nel lettore e che contenga la firma digitale, non solo l'accesso." + (problema == null ? "" : "\n\n" + problema));
                    return;
                }
                string pin = null;
                if (t.ChiedePin && (pin = Pin(t, scelti.Count)) == null) { stato.Text = "Firma annullata."; return; }
                Esegui(t, pin, scelti);
            });
        }

        public void Esegui(Tessera t, string pin, List<ListViewItem> scelti)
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
                        try { registro.Firma((Voce)i.Tag, t); }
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
