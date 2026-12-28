// Tessere di firma: prima i certificati che Windows già conosce, poi la libreria PKCS#11 del produttore.
using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Runtime.InteropServices;
using System.Security.Cryptography;
using System.Security.Cryptography.X509Certificates;
using System.Text;
using System.Text.RegularExpressions;

namespace FirmaTessera
{
    /// <summary>Un certificato di firma con la sua chiave, che non esce mai dalla tessera.</summary>
    abstract class Tessera : IDisposable
    {
        public X509Certificate2 Certificato;

        public abstract bool ChiedePin { get; }
        public virtual string Avviso { get { return null; } }
        public abstract void Apri(string pin);
        public abstract byte[] Firma(byte[] dati);
        public virtual void Dispose() { }

        public string Nome { get { return Certificato.GetNameInfo(X509NameType.SimpleName, false); } }

        public static string Fiscale(X509Certificate2 c)
        {
            Match m = Regex.Match(c.Subject.ToUpperInvariant(), "[A-Z]{6}[0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]");
            return m.Success ? m.Value : null;
        }

        /// <summary>Solo certificati di firma: quello per l'accesso non ha il "non ripudio".</summary>
        public static bool DiFirma(X509Certificate2 c)
        {
            foreach (X509Extension e in c.Extensions)
            {
                X509KeyUsageExtension uso = e as X509KeyUsageExtension;
                if (uso != null) return (uso.KeyUsages & X509KeyUsageFlags.NonRepudiation) != 0;
            }
            return false;
        }

        /// <summary>Senza codice fiscale dal server vale qualunque certificato di firma: il controllo resta al server.</summary>
        public static bool Di(Tessera t, string fiscale) { return fiscale == "" || Fiscale(t.Certificato) == fiscale; }

        /// <summary>Si ferma alla prima fonte con un certificato della persona; altrimenti restituisce tutto ciò che ha trovato.</summary>
        public static List<Tessera> Cerca(string fiscale, out string problema)
        {
            problema = null;
            List<Tessera> r = new List<Tessera>();
            X509Store s = new X509Store(StoreName.My, StoreLocation.CurrentUser);
            s.Open(OpenFlags.ReadOnly);
            foreach (X509Certificate2 c in s.Certificates)
                if (c.HasPrivateKey && DiFirma(c) && c.NotAfter > DateTime.Now) r.Add(new TesseraWindows { Certificato = c });
            s.Close();
            if (r.Any(t => Di(t, fiscale))) return r;
            foreach (string libreria in TesseraPkcs11.Librerie())
            {
                try { r.AddRange(TesseraPkcs11.Leggi(libreria)); }
                catch (Exception e) { problema = Path.GetFileName(libreria) + ": " + e.Message; }
                if (r.Any(t => Di(t, fiscale))) return r;
            }
            return r;
        }
    }

    /// <summary>Il PIN lo chiede la finestra del produttore della tessera.</summary>
    class TesseraWindows : Tessera
    {
        RSA chiave;

        public override bool ChiedePin { get { return false; } }

        public override void Apri(string pin)
        {
            chiave = Certificato.GetRSAPrivateKey();
            if (chiave == null) throw new Exception("Questo tipo di chiave non è ancora previsto.");
        }

        public override byte[] Firma(byte[] dati) { return chiave.SignData(dati, HashAlgorithmName.SHA256, RSASignaturePadding.Pkcs1); }
        public override void Dispose() { if (chiave != null) chiave.Dispose(); }
    }

    class TesseraPkcs11 : Tessera
    {
        [DllImport("kernel32", CharSet = CharSet.Unicode, SetLastError = true)] static extern IntPtr LoadLibraryEx(string f, IntPtr z, uint opzioni);
        [DllImport("kernel32", CharSet = CharSet.Ansi)] static extern IntPtr GetProcAddress(IntPtr m, string n);

        [StructLayout(LayoutKind.Sequential, Pack = 1)] struct Attributo { public uint Tipo; public IntPtr Valore; public uint Lungo; }
        [StructLayout(LayoutKind.Sequential, Pack = 1)] struct Meccanismo { public uint Tipo; public IntPtr Parametro; public uint Lungo; }

        delegate uint F1(IntPtr a);
        delegate uint FSlot([MarshalAs(UnmanagedType.U1)] bool presenti, uint[] slot, ref uint n);
        delegate uint FInfo(uint slot, byte[] info);
        delegate uint FApri(uint slot, uint opzioni, IntPtr a, IntPtr b, out uint sessione);
        delegate uint FChiudi(uint sessione);
        delegate uint FEntra(uint sessione, uint chi, byte[] pin, uint n);
        delegate uint FAttributi(uint sessione, uint oggetto, [In, Out] Attributo[] a, uint n);
        delegate uint FCerca(uint sessione, [In] Attributo[] a, uint n);
        delegate uint FTrova(uint sessione, uint[] oggetti, uint max, out uint n);
        delegate uint FPrepara(uint sessione, ref Meccanismo m, uint chiave);
        delegate uint FFirma(uint sessione, byte[] dati, uint n, byte[] firma, ref uint nf);

        const uint CLASSE = 0, VALORE = 0x11, ID = 0x102, SEMPRE_PIN = 0x202, CERTIFICATO = 1, PRIVATA = 3;

        static readonly Dictionary<string, IntPtr> moduli = new Dictionary<string, IntPtr>();
        IntPtr modulo; uint slot, sessione, opzioni; byte[] id, pin; bool sempre; uint chiave;

        public static IEnumerable<string> Librerie()
        {
            string s = Environment.SystemDirectory;
            return new[] { "bit4xpki.dll", "inp11lib.dll", "stPKCS11.dll", "asepkcs.dll", "eTPKCS11.dll" }.Select(n => Path.Combine(s, n)).Where(File.Exists);
        }

        T F<T>(string nome) where T : class { return Funzione<T>(modulo, nome); }

        static T Funzione<T>(IntPtr m, string nome) where T : class
        {
            IntPtr p = GetProcAddress(m, nome);
            if (p == IntPtr.Zero) throw new Exception("la libreria della tessera non ha " + nome);
            return (T)(object)Marshal.GetDelegateForFunctionPointer(p, typeof(T));
        }

        static void Controlla(uint r, string cosa)
        {
            if (r == 0) return;
            if (r == 0xA0) throw new Exception("PIN sbagliato. Attenzione: dopo pochi tentativi la tessera si blocca.");
            if (r == 0xA4) throw new Exception("Il PIN è bloccato: serve il PUK, con il programma del fornitore della tessera.");
            if (r == 0xA1 || r == 0xA2) throw new Exception("Il PIN non ha la lunghezza giusta.");
            if (r == 0x30 || r == 0x32 || r == 0xE0) throw new Exception("La tessera è stata tolta o non risponde.");
            throw new Exception(cosa + " non riuscita (codice 0x" + r.ToString("X") + ").");
        }

        public static List<Tessera> Leggi(string libreria)
        {
            IntPtr m;
            if (!moduli.TryGetValue(libreria, out m))
            {
                m = LoadLibraryEx(libreria, IntPtr.Zero, 0x1100); // cartella della libreria e di sistema, mai quella corrente
                if (m == IntPtr.Zero) throw new Exception("la libreria non si apre");
                uint i = Funzione<F1>(m, "C_Initialize")(IntPtr.Zero);
                if (i != 0x191) Controlla(i, "Apertura della libreria");
                moduli[libreria] = m;
            }
            FSlot elenco = Funzione<FSlot>(m, "C_GetSlotList");
            uint n = 0;
            Controlla(elenco(true, null, ref n), "Lettura dei lettori");
            uint[] slot = new uint[n];
            if (n > 0) Controlla(elenco(true, slot, ref n), "Lettura dei lettori");
            List<Tessera> r = new List<Tessera>();
            for (int k = 0; k < n; k++)
            {
                TesseraPkcs11 t = new TesseraPkcs11 { modulo = m, slot = slot[k] };
                byte[] info = new byte[512];
                if (t.F<FInfo>("C_GetTokenInfo")(t.slot, info) != 0) continue;
                t.opzioni = BitConverter.ToUInt32(info, 96); // dopo etichetta, produttore, modello e numero di serie
                Controlla(t.F<FApri>("C_OpenSession")(t.slot, 4, IntPtr.Zero, IntPtr.Zero, out t.sessione), "Apertura della tessera");
                foreach (uint o in t.Trova(CERTIFICATO, null))
                {
                    X509Certificate2 c;
                    try { c = new X509Certificate2(t.Leggi(o, VALORE)); } catch (CryptographicException) { continue; }
                    if (DiFirma(c) && c.NotAfter > DateTime.Now)
                        r.Add(new TesseraPkcs11 { modulo = m, slot = t.slot, sessione = t.sessione, opzioni = t.opzioni, Certificato = c, id = t.Leggi(o, ID) });
                }
            }
            return r;
        }

        List<uint> Trova(uint classe, byte[] conId)
        {
            GCHandle c = GCHandle.Alloc(BitConverter.GetBytes(classe), GCHandleType.Pinned), i = GCHandle.Alloc(conId ?? new byte[1], GCHandleType.Pinned);
            try
            {
                List<Attributo> a = new List<Attributo> { new Attributo { Tipo = CLASSE, Valore = c.AddrOfPinnedObject(), Lungo = 4 } };
                if (conId != null) a.Add(new Attributo { Tipo = ID, Valore = i.AddrOfPinnedObject(), Lungo = (uint)conId.Length });
                Controlla(F<FCerca>("C_FindObjectsInit")(sessione, a.ToArray(), (uint)a.Count), "Lettura della tessera");
                uint[] o = new uint[50]; uint n;
                uint r = F<FTrova>("C_FindObjects")(sessione, o, 50, out n);
                F<FChiudi>("C_FindObjectsFinal")(sessione);
                Controlla(r, "Lettura della tessera");
                return o.Take((int)n).ToList();
            }
            finally { c.Free(); i.Free(); }
        }

        byte[] Leggi(uint oggetto, uint tipo)
        {
            Attributo[] a = { new Attributo { Tipo = tipo } };
            uint r = F<FAttributi>("C_GetAttributeValue")(sessione, oggetto, a, 1);
            if (r != 0 || a[0].Lungo == uint.MaxValue || a[0].Lungo == 0) return new byte[0];
            byte[] v = new byte[a[0].Lungo];
            GCHandle h = GCHandle.Alloc(v, GCHandleType.Pinned);
            try { a[0].Valore = h.AddrOfPinnedObject(); Controlla(F<FAttributi>("C_GetAttributeValue")(sessione, oggetto, a, 1), "Lettura della tessera"); }
            finally { h.Free(); }
            return v;
        }

        // Se la tessera ha una tastiera sul lettore il PIN si scrive lì.
        public override bool ChiedePin { get { return (opzioni & 0x100) == 0; } }

        public override string Avviso
        {
            get
            {
                if ((opzioni & 0x40000) != 0) return "Il PIN è bloccato: serve il PUK.";
                if ((opzioni & 0x20000) != 0) return "Attenzione: resta un solo tentativo, poi la tessera si blocca.";
                if ((opzioni & 0x10000) != 0) return "Attenzione: il PIN è stato sbagliato di recente.";
                return null;
            }
        }

        public override void Apri(string codice)
        {
            if ((opzioni & 0x40000) != 0) throw new Exception(Avviso);
            pin = codice == null ? null : Encoding.UTF8.GetBytes(codice);
            uint r = F<FEntra>("C_Login")(sessione, 1, pin, pin == null ? 0 : (uint)pin.Length);
            if (r != 0x100) Controlla(r, "Apertura con il PIN");
            List<uint> k = Trova(PRIVATA, id);
            if (k.Count == 0) throw new Exception("Nella tessera non trovo la chiave di firma.");
            chiave = k[0];
            byte[] s = Leggi(chiave, SEMPRE_PIN);
            sempre = s.Length > 0 && s[0] != 0;
        }

        public override byte[] Firma(byte[] dati)
        {
            byte[] h;
            using (SHA256 sha = SHA256.Create()) h = sha.ComputeHash(dati);
            byte[] d = Der.Seq(Der.Alg(Der.SHA256), Der.Crea(4, h));
            Meccanismo m = new Meccanismo { Tipo = 1 };
            Controlla(F<FPrepara>("C_SignInit")(sessione, ref m, chiave), "Preparazione della firma");
            // Alcune tessere vogliono il PIN a ogni firma: si ripete quello appena scritto, solo per i documenti scelti.
            if (sempre) Controlla(F<FEntra>("C_Login")(sessione, 2, pin, pin == null ? 0 : (uint)pin.Length), "Conferma con il PIN");
            byte[] f = new byte[1024]; uint n = 1024;
            Controlla(F<FFirma>("C_Sign")(sessione, d, (uint)d.Length, f, ref n), "Firma");
            return f.Take((int)n).ToArray();
        }

        public override void Dispose()
        {
            if (pin != null) Array.Clear(pin, 0, pin.Length);
            pin = null;
            if (chiave != 0) F<FChiudi>("C_Logout")(sessione);
            chiave = 0;
        }
    }
}
