// Costruisce la firma (CMS con gli attributi CAdES/PAdES di base) e calcola qui l'impronta del documento.
using System;
using System.Collections.Generic;
using System.Linq;
using System.Security.Cryptography;
using System.Security.Cryptography.X509Certificates;
using System.Text;
using System.Text.RegularExpressions;

namespace FirmaRegistro
{
    static class Der
    {
        public const string SHA256 = "2.16.840.1.101.3.4.2.1";

        public static byte[] Crea(byte tipo, params byte[][] parti)
        {
            byte[] v = parti.SelectMany(p => p).ToArray();
            List<byte> r = new List<byte> { tipo };
            if (v.Length < 128) r.Add((byte)v.Length);
            else
            {
                byte[] n = BitConverter.GetBytes(v.Length).Reverse().SkipWhile(b => b == 0).ToArray();
                r.Add((byte)(128 | n.Length));
                r.AddRange(n);
            }
            r.AddRange(v);
            return r.ToArray();
        }

        public static byte[] Seq(params byte[][] parti) { return Crea(0x30, parti); }
        public static byte[] Oid(string oid) { return CryptoConfig.EncodeOID(oid); }
        public static byte[] Alg(string oid) { return Seq(Oid(oid), new byte[] { 5, 0 }); }
        public static byte[] Attr(string oid, byte[] valore) { return Seq(Oid(oid), Crea(0x31, valore)); }
    }

    static class Cms
    {
        /// <summary>Parte del PDF coperta dalla firma: tutto il file tranne il posto lasciato vuoto alla fine.</summary>
        public static byte[] DaFirmare(byte[] pdf)
        {
            Match m = Regex.Match(Encoding.GetEncoding("ISO-8859-1").GetString(pdf), @"/ByteRange\s*\[0 (\d+) (\d+) (\d+)\s*\]", RegexOptions.RightToLeft);
            if (!m.Success) throw new Exception("Il PDF non è pronto per la firma.");
            int da = int.Parse(m.Groups[1].Value), a = int.Parse(m.Groups[2].Value), n = int.Parse(m.Groups[3].Value);
            if (a + n != pdf.Length || da >= a || pdf[da] != '<' || pdf[a - 1] != '>') throw new Exception("Il PDF non è pronto per la firma.");
            for (int i = da + 1; i < a - 1; i++) if (pdf[i] != '0') throw new Exception("Il posto della firma non è vuoto.");
            byte[] r = new byte[da + n];
            Buffer.BlockCopy(pdf, 0, r, 0, da);
            Buffer.BlockCopy(pdf, a, r, da, n);
            return r;
        }

        public static byte[] Firma(byte[] dati, Tessera t, bool conOra)
        {
            X509Certificate2 c = t.Certificato;
            byte[] impronta, delCertificato;
            using (SHA256 h = SHA256.Create()) { impronta = h.ComputeHash(dati); delCertificato = h.ComputeHash(c.RawData); }
            List<byte[]> a = new List<byte[]> {
                Der.Attr("1.2.840.113549.1.9.3", Der.Oid("1.2.840.113549.1.7.1")),
                Der.Attr("1.2.840.113549.1.9.4", Der.Crea(4, impronta)),
                Der.Attr("1.2.840.113549.1.9.16.2.47", Der.Seq(Der.Seq(Der.Seq(Der.Crea(4, delCertificato)))))
            };
            if (conOra) a.Add(Der.Attr("1.2.840.113549.1.9.5", Der.Crea(0x17, Encoding.ASCII.GetBytes(DateTime.UtcNow.ToString("yyMMddHHmmss") + "Z"))));
            byte[][] attributi = a.OrderBy(x => BitConverter.ToString(x), StringComparer.Ordinal).ToArray();
            byte[] firma = t.Firma(Der.Crea(0x31, attributi));
            using (RSA pubblica = c.GetRSAPublicKey())
                if (pubblica == null || !pubblica.VerifyData(Der.Crea(0x31, attributi), firma, HashAlgorithmName.SHA256, RSASignaturePadding.Pkcs1)) throw new Exception("La tessera ha dato una firma non valida.");
            byte[] seriale = c.GetSerialNumber().Reverse().ToArray();
            byte[] chi = Der.Seq(new byte[] { 2, 1, 1 }, Der.Seq(c.IssuerName.RawData, Der.Crea(2, seriale)), Der.Alg(Der.SHA256), Der.Crea(0xA0, attributi), Der.Alg("1.2.840.113549.1.1.1"), Der.Crea(4, firma));
            byte[] corpo = Der.Seq(new byte[] { 2, 1, 1 }, Der.Crea(0x31, Der.Alg(Der.SHA256)), Der.Seq(Der.Oid("1.2.840.113549.1.7.1")), Der.Crea(0xA0, c.RawData), Der.Crea(0x31, chi));
            return Der.Seq(Der.Oid("1.2.840.113549.1.7.2"), Der.Crea(0xA0, corpo));
        }
    }
}
