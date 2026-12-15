/* ==========================================
   e-FAIL 2.0 : API LAYER (Laravel + MySQL)
 
   Modul yang disambungkan:
   Log masuk / keluar, Dashboard (statistik + audit trail),
   Pembukaan Fail (Umum/Peribadi), Pembukaan Jilid Baharu,
   Pengemaskinian (Naik Taraf), Pinjaman, Pemulangan, Pemindahan,
   Pengesahan, Sejarah Permohonan, Carian / Masterlist, Laporan,
   Pelupusan, Notifikasi, Pengurusan Pengguna.
   (Tetapan Pengguna kekal setempat: ia hanya pilihan paparan.)
========================================== */
(function () {
    "use strict";

    const API_BASE = window.EFAIL_API_BASE || (
    window.location.port === "5501"
        ? "http://127.0.0.1:8000/api"
        : window.location.origin + "/api"
);
    const TOKEN_KEY = "efail_token";

    let profilAktif = {};

    const cache = {
        files: [],
        filesById: new Map(),
        masterlist: [],
        failUmum: [],
        failPeribadi: [],
        jilidUmum: [],
        jilidPeribadi: [],
        permohonan: [],
        pengguna: []
    };

    /* ==========================================
       1. HTTP
    ========================================== */

    function getToken() { return sessionStorage.getItem(TOKEN_KEY); }

    async function apiFetch(path, { method = "GET", body } = {}) {
        const headers = { "Accept": "application/json" };
        if (body !== undefined) headers["Content-Type"] = "application/json";
        if (getToken()) headers["Authorization"] = "Bearer " + getToken();

        let res;
        try {
            res = await fetch(API_BASE + path, {
                method,
                headers,
                body: body !== undefined ? JSON.stringify(body) : undefined
            });
        } catch (e) {
            throw new Error("Tidak dapat berhubung dengan pelayan (" + API_BASE + "). Pastikan 'php artisan serve' sedang berjalan dan CORS dibenarkan.");
        }

        let data = null;
        try { data = await res.json(); } catch (e) { /* tiada body */ }

        if (res.status === 401) {
            sessionStorage.removeItem(TOKEN_KEY);
            paparLogMasuk("Sesi tamat. Sila log masuk semula.");
            throw new Error("Sesi tamat.");
        }
        if (!res.ok) {
            let mesej = (data && data.message) || ("Ralat pelayan (" + res.status + ")");
            if (data && data.errors) {
                const pertama = Object.values(data.errors)[0];
                if (pertama && pertama[0]) mesej = pertama[0];
            }
            throw new Error(mesej);
        }
        return data;
    }

    // Ambil semua halaman paginate() Laravel. Menyokong {data:[...], last_page}
    // dan {data:{data:[...], last_page}} (pengguna).
    async function ambilSemuaHalaman(path) {
        let semua = [], halaman = 1, terakhir = 1;
        do {
            const sep = path.includes("?") ? "&" : "?";
            const res = await apiFetch(path + sep + "page=" + halaman);
            const pembungkus = Array.isArray(res.data) ? res : (res.data || {});
            semua = semua.concat(pembungkus.data || []);
            terakhir = pembungkus.last_page || 1;
            halaman++;
        } while (halaman <= terakhir && halaman <= 50);
        return semua;
    }

    /* ==========================================
       2. PROFIL & LOG MASUK
    ========================================== */

    function profilSemasa() {
        return profilAktif;
    }

    function adalahPentadbir() { return profilSemasa().role === "Pentadbir"; }

    function simpanProfil(u) {
        // Keep personal profile fields in memory only; persist only the non-sensitive role label.
        profilAktif = {
            id: String(u.id),
            nama: u.name,
            emel: u.email,
            noKP: u.no_kp || "",
            jawatan: u.position || "-",
            bahagian: u.department || "-",
            role: u.role,
            tarafFail: u.clearance_level || "Terbuka"
        };
        localStorage.setItem("efail_demo_role", u.role);
        localStorage.removeItem("efail_demo_profile");
    }

    function paparLogMasuk(mesej) {
        if (document.getElementById("efailLoginOverlay")) return;
        const o = document.createElement("div");
        o.id = "efailLoginOverlay";
        o.style.cssText = "position:fixed;inset:0;background:rgba(15,23,42,.8);z-index:99999;display:flex;align-items:center;justify-content:center;font-family:inherit";
        o.innerHTML =
            '<div style="background:#fff;border-radius:12px;padding:28px;width:340px;max-width:90vw">' +
            '<h2 style="margin:0 0 6px">Log Masuk e-FAIL</h2>' +
            '<p id="efailLoginMsg" style="margin:0 0 14px;color:#64748b;font-size:14px"></p>' +
            '<input id="efailLoginStaff" placeholder="No. Staf" autocomplete="username" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;box-sizing:border-box">' +
            '<button id="efailLoginBtn" type="button" style="margin-top:14px;width:100%;padding:10px;border:0;border-radius:8px;background:#183153;color:#fff;cursor:pointer">Log Masuk</button>' +
            '</div>';
        document.body.appendChild(o);

        const msg = o.querySelector("#efailLoginMsg");
        msg.textContent = mesej || "Masukkan No. Staf (mod pembangunan, sehingga SSO disambungkan).";

        async function hantar() {
            const staffNo = o.querySelector("#efailLoginStaff").value.trim();
            if (!staffNo) { msg.textContent = "Sila masukkan No. Staf."; return; }
            try {
                const res = await apiFetch("/login", { method: "POST", body: { staff_no: staffNo } });
                sessionStorage.setItem(TOKEN_KEY, res.token);
                simpanProfil(res.user);
                location.reload(); // permissions.js membaca peranan semasa dimuatkan
            } catch (e) { msg.textContent = e.message; }
        }
        o.querySelector("#efailLoginBtn").addEventListener("click", hantar);
        o.querySelector("#efailLoginStaff").addEventListener("keydown", e => { if (e.key === "Enter") hantar(); });
    }

  window.efailLogout = function () {
    const token = getToken();

    // Tamatkan sesi browser.
    sessionStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem("efail_demo_profile");
    localStorage.removeItem("efail_demo_role");

    // Buang popup login lama jika ada.
    const loginOverlay = document.getElementById("efailLoginOverlay");
    if (loginOverlay) loginOverlay.remove();

    // Paparkan popup login semula.
    paparLogMasuk();

    // Hantar permintaan logout menggunakan token lama.
    if (token) {
        fetch(API_BASE + "/logout", {
            method: "POST",
            headers: {
                "Accept": "application/json",
                "Authorization": "Bearer " + token
            }
        }).catch(() => {});
    }
};

    // Profil sebenar menggantikan profil demo.
    window.dapatkanProfilPenggunaDemo = function () {
        const p = profilSemasa();
        return {
            nama: p.nama || "-",
            jawatan: p.jawatan || "-",
            bahagian: p.bahagian || "-",
            id: p.id || "",
            emel: p.emel || "",
            noKP: p.noKP || "",
            tarafFail: p.tarafFail || "Terbuka",
            role: p.role || "Pengguna"
        };
    };

    /* ==========================================
       3. PEMETAAN DATA (backend snake_case -> frontend)
    ========================================== */

    const LABEL = {
        tajuk_fail: "Tajuk Fail", deskripsi_fail: "Deskripsi Fail", bahagian: "Bahagian / Seksyen",
        peringkat_fail: "Peringkat Fail", tarikh_permohonan: "Tarikh Permohonan",
        lokasi_penyimpanan: "Lokasi Penyimpanan Fail", keterangan_lokasi: "Keterangan Lokasi Fail",
        catatan: "Catatan", no_ic: "No IC", maklumat_fail: "Maklumat Fail", jawatan: "Jawatan",
        no_fail: "No. Fail", jilid_no: "Jilid", tajuk: "Tajuk Fail", deskripsi: "Deskripsi",
        lokasi: "Lokasi", status_jilid_semasa: "Status Jilid Semasa",
        nilai_semasa: "Nilai Semasa", perubahan_diminta: "Perubahan Diminta",
        sebab_kemaskini: "Sebab Kemaskini", bilangan_lampiran: "Bilangan Lampiran",
        tarikh_kandungan_pertama: "Tarikh Kandungan Pertama",
        tarikh_kandungan_terakhir: "Tarikh Kandungan Terakhir",
        tarikh_penutupan: "Tarikh Penutupan", jilid_dicadangkan: "Jilid Dicadangkan",
        peminjam: "Peminjam", tarikh_pemulangan: "Tarikh Pemulangan",
        lokasi_asal: "Lokasi Asal", lokasi_baharu: "Lokasi Baharu", status_rekod: "Status Rekod",
        tarikh_tindakan_akhir: "Tarikh Tindakan Akhir", sebab_pemindahan: "Sebab Pemindahan"
    };

    function labelMedan(k) {
        return LABEL[k] || k.replace(/_/g, " ").replace(/\b\w/g, c => c.toUpperCase());
    }

    function ratakan(obj, awalan, hasil) {
        Object.entries(obj || {}).forEach(([k, v]) => {
            const nama = (awalan ? awalan + " - " : "") + labelMedan(k);
            if (v && typeof v === "object" && !Array.isArray(v)) ratakan(v, nama, hasil);
            else hasil[nama] = v === null || v === undefined ? "" : String(v);
        });
        return hasil;
    }

    const JENIS_FRONTEND = {
        "pembukaan-fail": "pembukaan-fail",
        "pembukaan-jilid": "pembukaan jilid",
        "pinjaman-fail": "pinjaman",
        "pengemaskinian-fail": "naik-taraf",
        "pemulangan-fail": "pemulangan",
        "pemindahan-fail": "pemindahan",
        "penutupan-fail": "penutupan"
    };

    function modulUntuk(app) {
        const kat = app.kategori_fail === "peribadi" ? "Fail Peribadi" : "Fail Umum";
        switch (app.jenis_permohonan) {
            case "pembukaan-fail": return "Pembukaan Fail - " + kat;
            case "pembukaan-jilid": return "Pembukaan Jilid Baharu - " + kat;
            case "pinjaman-fail": return "Pinjaman Fail - " + kat;
            case "pengemaskinian-fail": return "Pengemaskinian Fail";
            case "pemulangan-fail": return "Pemulangan Fail - " + kat;
            case "pemindahan-fail": return "Pemindahan Fail";
            case "penutupan-fail": return "Penutupan Fail";
            default: return app.jenis_permohonan || "-";
        }
    }

    function formatTarikh(iso) {
        if (!iso) return "-";
        const d = new Date(iso);
        return isNaN(d) ? String(iso) : d.toLocaleString("ms-MY");
    }

    // Satu baris jadual `files` = satu jilid (item Masterlist).
    function petakanVolume(f) {
        const kod = f.kategori === "peribadi" ? "peribadi" : "umum";
        const rootId = f.parent_file_id || f.id;
        return {
            id: String(f.id),
            apiId: f.id,
            idFail: String(rootId),
            failId: String(rootId),
            kategori: kod === "peribadi" ? "Fail Peribadi" : "Fail Umum",
            kategoriKod: kod,
            jenisRekod: f.parent_file_id ? "Jilid" : "Fail",
            noFail: f.no_fail || "",
            tajuk: f.tajuk || "",
            deskripsi: f.deskripsi || "",
            peringkat: f.peringkat_fail || "",
            jilid: Number(f.jilid_no) || 1,
            lokasi: f.lokasi || "",
            keteranganLokasi: f.keterangan_lokasi || "",
            catatan: f.catatan || "",
            bahagian: f.bahagian || "",
            statusJilid: f.status_jilid || "Aktif",
            statusPinjaman: f.status_pinjaman || "Tersedia",
            statusFail: f.status_fail || "Aktif",
            peminjam: f.peminjam || null,
            tarikhPinjam: f.tarikh_pinjam || null,
            tarikhPulang: f.tarikh_pulang || null,
            tarikhKelulusan: f.tarikh_kelulusan || null,
            tarikhPendaftaran: f.created_at || null,
            lastActivity: f.last_activity_at || null,
            noIC: f.no_ic || "",
            maklumatFail: f.maklumat_fail || "",
            jawatan: f.jawatan || ""
        };
    }

    function binaCacheFail(senaraiFail) {
        cache.files = senaraiFail || [];
        cache.filesById = new Map(cache.files.map(f => [f.id, f]));

        const volumes = cache.files.map(petakanVolume);

        const boleh = typeof bolehAksesTarafFail === "function" ? bolehAksesTarafFail : () => true;
        cache.masterlist = volumes
            .filter(v => boleh(v.peringkat))
            .sort((a, b) =>
                String(a.noFail).localeCompare(String(b.noFail), "ms") ||
                String(a.kategori).localeCompare(String(b.kategori), "ms") ||
                a.jilid - b.jilid
            );

        // "Fail" = jilid terkini bagi setiap fail induk, dengan id = id fail induk.
        const kumpulan = new Map();
        cache.masterlist.forEach(v => {
            const lama = kumpulan.get(v.idFail);
            if (!lama || v.jilid > lama.jilid) kumpulan.set(v.idFail, v);
        });
        const fail = Array.from(kumpulan.values()).map(v => ({ ...v, id: v.idFail }));
        cache.failUmum = fail.filter(v => v.kategoriKod === "umum");
        cache.failPeribadi = fail.filter(v => v.kategoriKod === "peribadi");

        cache.jilidUmum = cache.masterlist.filter(v => v.kategoriKod === "umum");
        cache.jilidPeribadi = cache.masterlist.filter(v => v.kategoriKod === "peribadi");
    }

    function petakanPermohonan(app) {
        const f = app.file || cache.filesById.get(app.file_id) || null;
        const pemohon = app.pemohon || {};
        const m = app.maklumat_permohonan || {};

        const maklumat = ratakan(m, "", {});
        maklumat["Maklumat Pemohon"] = pemohon.name || "-";
        if (!maklumat["Bahagian / Seksyen"]) maklumat["Bahagian / Seksyen"] = pemohon.department || "-";
        if (app.catatan_pemohon) maklumat["Catatan Pemohon"] = app.catatan_pemohon;

        const rootId = f ? (f.parent_file_id || f.id) : null;

        return {
            id: app.no_permohonan,
            apiId: app.id,
            modul: modulUntuk(app),
            jenisTransaksi: JENIS_FRONTEND[app.jenis_permohonan] || app.jenis_permohonan,
            jenisAsal: app.jenis_permohonan,
            kategori: app.kategori_fail || "",
            kategoriFail: app.kategori_fail || "",
            maklumat,
            sokongan: {},
            failId: rootId ? String(rootId) : "",
            jilidId: app.file_id ? String(app.file_id) : "",
            noFail: (f && f.no_fail) || m.no_fail || "",
            jilid: f ? Number(f.jilid_no) : (m.jilid_no || ""),
            pemohonNama: pemohon.name || "-",
            pemohonId: String(app.pemohon_id),
            pemohonEmel: pemohon.email || "",
            pemohonNoKP: pemohon.no_kp || "",
            pemohonJawatan: pemohon.position || "-",
            pemohonBahagian: pemohon.department || "-",
            status: app.status,
            catatanPentadbir: app.catatan_pelulus || "",
            disahkanOleh: app.pelulus ? app.pelulus.name : "",
            tarikhPermohonan: formatTarikh(app.submitted_at || app.created_at),
            tarikhTindakanPentadbir: app.decided_at ? formatTarikh(app.decided_at) : ""
        };
    }

    function petakanPengguna(u) {
        return {
            id: String(u.id),
            apiId: u.id,
            nama: u.name || "",
            noStaf: u.staff_no || "",
            noKP: u.no_kp || "",
            emel: u.email || "",
            telefon: u.telefon || "",
            jawatan: u.position || "",
            bahagian: u.department || "",
            tarafFail: u.clearance_level || "Terbuka",
            peranan: u.role || "",
            status: u.is_active ? "Aktif" : "Tidak Aktif"
        };
    }

    /* ==========================================
       4. MUAT DATA DARI API & SEGARKAN PAPARAN
    ========================================== */

    function banner(mesej) {
        let el = document.getElementById("efailApiBanner");
        if (!el) {
            el = document.createElement("div");
            el.id = "efailApiBanner";
            el.style.cssText = "position:fixed;left:50%;transform:translateX(-50%);bottom:16px;background:#7f1d1d;color:#fff;padding:10px 16px;border-radius:8px;z-index:99998;font-size:14px;max-width:90vw";
            document.body.appendChild(el);
        }
        el.textContent = mesej;
        el.style.display = mesej ? "block" : "none";
    }

    async function muatSemua() {
        const admin = adalahPentadbir();
        try {
            const [fail, milikSaya, semua, pengguna] = await Promise.all([
                apiFetch("/files"),
                ambilSemuaHalaman("/applications/my"),
                admin ? apiFetch("/applications/all") : Promise.resolve(null),
                admin ? ambilSemuaHalaman("/users?per_page=200").catch(() => []) : Promise.resolve([])
            ]);

            binaCacheFail(fail.data || []);

            const peta = new Map();
            milikSaya.forEach(a => peta.set(a.id, a));
            if (semua && Array.isArray(semua.data)) semua.data.forEach(a => peta.set(a.id, a));

            cache.permohonan = Array.from(peta.values())
                .sort((a, b) => b.id - a.id)
                .map(petakanPermohonan);

            cache.pengguna = pengguna.map(petakanPengguna);
            banner("");
        } catch (e) {
            console.error("e-FAIL API:", e);
            if (e.message !== "Sesi tamat.") banner("Gagal memuat data: " + e.message);
        }
        segarkanSemua();
    }

    function isiTahunLaporan() {
        const pilih = document.getElementById("laporanTahun");
        if (!pilih || typeof tahunRekodLaporan !== "function") return;
        const nilaiAsal = pilih.value;
        const tahun = [...new Set(cache.masterlist.map(tahunRekodLaporan).filter(Boolean))].sort().reverse();
        pilih.innerHTML = '<option value="">Semua Tahun</option>' +
            tahun.map(x => `<option value="${escapeHTML(x)}">${escapeHTML(x)}</option>`).join("");
        pilih.value = nilaiAsal;
    }

    function segarkanSemua() {
        // Pembolehubah global yang dibaca terus oleh permohonan-jilid.js
        try { senaraiFailUmum = cache.failUmum; } catch (e) { /* tiada */ }
        try { senaraiFailPeribadi = cache.failPeribadi; } catch (e) { /* tiada */ }

        const panggil = (nama, ...arg) => {
            if (typeof window[nama] !== "function") return;
            try { window[nama](...arg); } catch (e) { console.error(nama, e); }
        };

        panggil("refreshPaparanPermohonan"); // notifikasi, sejarah, pengesahan, dashboard, pinjaman, pemulangan
        ["umum", "peribadi"].forEach(k => {
            panggil("paparJadualJilid", k);
            panggil("paparJadualNaikTaraf", k);
        });
        panggil("paparSenaraiFailUmum");
        panggil("paparSenaraiFailPeribadi");
        panggil("paparPilihanPemindahan");
        panggil("paparSenaraiPelupusan");
        isiTahunLaporan();
        panggil("paparLaporan");
        panggil("paparSenaraiPengguna");
        panggil("paparkanProfilPenggunaDemo");
    }

    /* ==========================================
       5. PENIMPAAN FUNGSI BACAAN (modul lain membaca data melalui ini)
    ========================================== */

    window.dapatkanMasterlist = () => cache.masterlist;
    window.dapatkanSenaraiFailUmum = () => cache.failUmum;
    window.dapatkanSenaraiFailPeribadi = () => cache.failPeribadi;
    window.dapatkanSenaraiJilidUmum = () => cache.jilidUmum;
    window.dapatkanSenaraiJilidPeribadi = () => cache.jilidPeribadi;
    window.dapatkanSenaraiPermohonan = () => cache.permohonan;
    window.dapatkanSenaraiPengguna = () => cache.pengguna;

    // Pemuat lama yang memanggil API tanpa token digantikan.
    window.muatTurunFailUmumDariAPI = async () => cache.failUmum;
    window.muatTurunFailPeribadiDariAPI = async () => cache.failPeribadi;

    // Audit trail Pelupusan: aktiviti terakhir setiap jilid (last_activity_at dari pangkalan data).
    window.dapatkanSenaraiAuditTrail = function () {
        return cache.masterlist
            .filter(v => v.lastActivity)
            .map(v => ({
                id: "AUD-" + v.id,
                failId: v.idFail,
                jilidId: v.id,
                noFail: v.noFail,
                jilid: v.jilid,
                kategori: v.kategori,
                aktiviti: "Aktiviti Terakhir",
                tindakan: "Aktiviti Terakhir",
                status: "",
                tarikhMasa: v.lastActivity
            }));
    };

    // Carian: sama seperti asal, tetapi Bahagian dipadankan dengan awalan ("SPR" = "SPR - Seksyen ...").
    window.carianRekodFail = function (kategori = "semua", kataKunci = "", penapis = {}) {
        const carian = String(kataKunci || "").trim().toLowerCase();
        const bahagian = String(penapis.bahagian || "").trim().toLowerCase();
        const statusJilid = String(penapis.statusJilid || "").trim();
        const statusPinjaman = String(penapis.statusPinjaman || "").trim();

        return cache.masterlist.filter(fail => {
            if (kategori !== "semua" && fail.kategoriKod !== kategori) return false;

            const teks = [fail.noFail, fail.tajuk, fail.deskripsi, fail.peringkat, fail.lokasi,
                fail.keteranganLokasi, fail.catatan, fail.bahagian, fail.jilid, fail.statusJilid,
                fail.statusFail, fail.statusPinjaman].map(n => String(n ?? "").toLowerCase()).join(" ");
            if (carian && !teks.includes(carian)) return false;

            if (bahagian) {
                const b = String(fail.bahagian || "").toLowerCase();
                if (b !== bahagian && !b.startsWith(bahagian + " ")) return false;
            }
            if (statusJilid && fail.statusJilid !== statusJilid) return false;
            if (statusPinjaman && fail.statusPinjaman !== statusPinjaman) return false;
            return true;
        });
    };

    /* ==========================================
       6. PENIMPAAN FUNGSI TULISAN LAMA (elak tulis senyap ke localStorage)
    ========================================== */

    function tulisanDisekat(nama) {
        return function () {
            console.warn(nama + "() dinyahaktifkan: data disimpan melalui API.");
            return false;
        };
    }
    ["simpanSenaraiFailUmum", "simpanSenaraiFailPeribadi",
     "simpanSenaraiJilidUmum", "simpanSenaraiJilidPeribadi",
     "simpanRekodAudit", "simpanSenaraiPengguna", "simpanPengguna"
    ].forEach(n => { window[n] = tulisanDisekat(n); });
    // Block any remaining legacy direct storage writes for system records.
    window.simpanStorageSenarai = tulisanDisekat("simpanStorageSenarai");

    window.simpanPermohonan = function () {
        alert("Permohonan ini tidak dapat disimpan kerana modul tersebut belum disambungkan ke pelayan.");
        return false;
    };

    window.resetSemuaDataDemo = function () {
        alert("Data kini disimpan dalam pangkalan data. Reset data demo tidak lagi tersedia.");
    };

    /* ==========================================
       7. PEMBANTU HANTAR PERMOHONAN
    ========================================== */

    function bersihkan(obj) {
        const hasil = {};
        Object.entries(obj).forEach(([k, v]) => {
            if (v !== "" && v !== null && v !== undefined) hasil[k] = v;
        });
        return hasil;
    }

    function noRujukan(res) {
        return (res && res.data && res.data.no_permohonan) || "";
    }

    function cariVolume(idFail, jilid) {
        return cache.masterlist.find(v =>
            v.idFail === String(idFail) && v.jilid === Number(jilid)
        );
    }

    function idJilidAktif(idFail) {
        const semua = cache.masterlist.filter(v => v.idFail === String(idFail));
        const aktif = semua.filter(v => v.statusJilid === "Aktif").sort((a, b) => b.jilid - a.jilid)[0];
        const terkini = semua.slice().sort((a, b) => b.jilid - a.jilid)[0];
        const pilihan = aktif || terkini;
        return pilihan ? pilihan.apiId : Number(idFail);
    }

    function kunciButang(butang, kunci) {
        if (butang && butang.tagName === "BUTTON") butang.disabled = kunci;
    }

    /* ==========================================
       8. PEMBUKAAN FAIL (Umum / Peribadi)
    ========================================== */

    function keTarikhISO(nilai) {
        if (!nilai) return "";
        if (/^\d{4}-\d{2}-\d{2}$/.test(nilai)) return nilai;
        const m = nilai.match(/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/);
        return m ? m[3] + "-" + m[2].padStart(2, "0") + "-" + m[1].padStart(2, "0") : nilai;
    }

    window.hantarPermohonanPendaftaran = async function () {
        const form = document.querySelector(
            "#page-buka-umum.page--active #formPendaftaran, " +
            "#page-buka-peribadi.page--active #formPendaftaranPeribadi"
        );
        if (!form) { alert("Sila buka borang Pembukaan Fail Umum atau Peribadi terlebih dahulu."); return; }
        if (!form.checkValidity()) { form.reportValidity(); return; }

        const kategori = form.id === "formPendaftaranPeribadi" ? "peribadi" : "umum";
        const m = kumpulMaklumatBorangPendaftaran(form);

        const maklumat = bersihkan({
            tajuk_fail: m["Tajuk Fail"],
            deskripsi_fail: m["Deskripsi Fail"],
            bahagian: m["Bahagian / Seksyen"],
            peringkat_fail: m["Peringkat Fail"],
            tarikh_permohonan: keTarikhISO(m["Tarikh Permohonan"]),
            lokasi_penyimpanan: m["Lokasi Penyimpanan Fail"],
            keterangan_lokasi: m["Keterangan Lokasi Fail"],
            catatan: m["Catatan"]
        });
        if (kategori === "peribadi") {
            maklumat.no_ic = m["No IC"];
            maklumat.maklumat_fail = m["Maklumat Fail"];
            maklumat.jawatan = m["Jawatan"];
        }

        const butang = document.activeElement;
        kunciButang(butang, true);
        try {
            const res = await apiFetch("/applications", {
                method: "POST",
                body: { kategori_fail: kategori, maklumat_permohonan: maklumat }
            });
            await muatSemua();
            alert(
                "Permohonan Pembukaan Fail berjaya dihantar untuk pengesahan Pentadbir.\n\n" +
                "Kategori: " + (kategori === "peribadi" ? "Fail Peribadi" : "Fail Umum") +
                "\nNo. Rujukan: " + noRujukan(res) +
                "\nStatus: Menunggu Pengesahan"
            );
            form.reset();
            if (typeof isiMaklumatPemohonDalamBorang === "function") isiMaklumatPemohonDalamBorang(form);
        } catch (e) {
            alert("Permohonan gagal dihantar:\n" + e.message);
        } finally {
            kunciButang(butang, false);
        }
    };

    /* ==========================================
       9. PEMBUKAAN JILID BAHARU
    ========================================== */

    window.hantarPermohonanJilid = async function (event) {
        event.preventDefault();
        const form = event.currentTarget;
        const kategori = form.id === "formJilidPeribadi" ? "peribadi" : "umum";
        const config = konfigurasiBorangJilid[kategori];

        if (!config || !failJilidDipilih || failJilidDipilih.kategori !== kategori) {
            alert("Sila pilih rekod fail yang betul terlebih dahulu.");
            return;
        }
        if (!form.checkValidity()) { form.reportValidity(); return; }

        const maklumat = bersihkan({
            peringkat_fail: dapatkanNilai(config.peringkat),
            lokasi: dapatkanNilai(config.lokasi),
            keterangan_lokasi: dapatkanNilai(config.keteranganLokasi),
            catatan: dapatkanNilai(config.catatan),
            tajuk: dapatkanNilai(config.tajuk),
            deskripsi_fail: dapatkanNilai(config.deskripsi),
            no_fail: dapatkanNilai(config.noFail),
            jilid_dicadangkan: dapatkanNilai(config.jilid),
            sebab_kemaskini: dapatkanNilai(config.sebab),
            bilangan_lampiran: dapatkanNilai(config.bilanganLampiran),
            tarikh_kandungan_pertama: dapatkanNilai(config.tarikhPertama),
            tarikh_kandungan_terakhir: dapatkanNilai(config.tarikhTerakhir),
            tarikh_penutupan: dapatkanNilai(config.tarikhPenutupan),
            jawatan: config.jawatan ? dapatkanNilai(config.jawatan) : ""
        });

        const idFail = failJilidDipilih.id;
        try {
            const res = await apiFetch("/applications/jilid", {
                method: "POST",
                body: { file_id: idJilidAktif(idFail), maklumat_permohonan: maklumat }
            });
            await muatSemua();
            alert(
                "Permohonan berjaya dihantar untuk pengesahan Pentadbir.\n\n" +
                "No. Rujukan: " + noRujukan(res) + "\nStatus: Menunggu Pengesahan"
            );
            form.reset();
            tutupModalJilid(kategori);
            failJilidDipilih = null;
        } catch (e) {
            alert("Permohonan gagal dihantar:\n" + e.message);
        }
    };

    /* ==========================================
       10. PENGEMASKINIAN FAIL (Naik Taraf)
    ========================================== */

    window.hantarPermohonanNaikTaraf = async function (form, kategori) {
        const akhiran = kategori === "peribadi" ? "Peribadi" : "Umum";
        const idFail = document.getElementById("naikTarafFailId" + akhiran)?.value;
        const jilidAsal = document.getElementById("naikTarafJilidAsal" + akhiran)?.value;
        const volume = cariVolume(idFail, jilidAsal);

        if (!volume) {
            alert("Rekod fail tidak dijumpai. Sila buat carian dan pilih fail semula.");
            return;
        }
        if (!form.checkValidity()) { form.reportValidity(); return; }

        const ambil = id => document.getElementById(id + akhiran)?.value.trim() || "";

        const catatanPemohon = [
            ambil("naikTarafSebab") && "Sebab kemaskini: " + ambil("naikTarafSebab"),
            ambil("naikTarafTarikh") && "Tarikh pengemaskinian: " + ambil("naikTarafTarikh")
        ].filter(Boolean).join(". ");

        const body = bersihkan({
            file_id: volume.apiId,
            tajuk: ambil("naikTarafTajuk"),
            deskripsi: ambil("naikTarafKeterangan"),
            peringkat_fail: ambil("naikTarafPeringkat"),
            lokasi: ambil("naikTarafLokasi"),
            catatan: ambil("naikTarafCatatan"),
            catatan_pemohon: catatanPemohon
        });

        try {
            const res = await apiFetch("/applications/pengemaskinian", { method: "POST", body });
            await muatSemua();
            alert(
                "Permohonan Pengemaskinian Fail berjaya dihantar!\n\n" +
                "No. Fail: " + volume.noFail + "\nNo. Rujukan: " + noRujukan(res)
            );
            form.reset();
            tutupPopupNaikTaraf(kategori);
        } catch (e) {
            alert("Permohonan gagal dihantar:\n" + e.message);
        }
    };

    /* ==========================================
       11. PINJAMAN FAIL
    ========================================== */

    window.hantarPermohonanPinjaman = async function (event) {
        event?.preventDefault();
        const idForm = event?.currentTarget?.id || "formPinjaman";
        const kategori = idForm === "formPinjamanPeribadi" ? "peribadi" : "umum";
        const config = konfigurasiPinjaman[kategori];
        const form = document.getElementById(config.form);
        const pilihan = failPinjamanDipilih[kategori];

        if (!form || !form.checkValidity()) { form?.reportValidity(); return; }
        if (!pilihan) { alert("Sila pilih fail terlebih dahulu."); return; }

        const volume = cariVolume(pilihan.failId, pilihan.jilid);
        if (!volume) { alert("Rekod jilid tidak dijumpai. Sila muat semula halaman."); return; }

        const tujuan = document.getElementById(config.fields.tujuan)?.value.trim() || "";
        const catatan = document.getElementById(config.fields.catatan)?.value.trim() || "";
        const catatanPemohon = [tujuan && "Tujuan: " + tujuan, catatan && "Catatan: " + catatan]
            .filter(Boolean).join(". ");

        try {
            const res = await apiFetch("/applications/pinjaman", {
                method: "POST",
                body: bersihkan({ file_id: volume.apiId, catatan_pemohon: catatanPemohon })
            });
            await muatSemua();
            alert(
                "Permohonan Pinjaman Fail berjaya dihantar untuk pengesahan Pentadbir.\n\n" +
                "No. Fail: " + pilihan.noFail + "\nJilid: " + pilihan.jilid +
                "\nNo. Rujukan: " + noRujukan(res)
            );
            tutupModalPinjaman(kategori);
        } catch (e) {
            alert("Permohonan gagal dihantar:\n" + e.message);
        }
    };

    /* ==========================================
       12. PEMULANGAN FAIL
    ========================================== */

    window.hantarPermohonanPemulangan = async function (event, kategori) {
        event?.preventDefault();
        const config = konfigurasiPemulanganAktif(kategori);
        const form = document.getElementById(config.form);
        if (!form || !form.reportValidity()) return;

        const idJilid = document.getElementById(config.select).value;
        const jilid = cache.masterlist.find(v =>
            v.id === String(idJilid) && v.statusPinjaman === "Dipinjam"
        );
        if (!jilid) {
            alert("Sila pilih jilid yang masih berstatus Dipinjam.");
            paparPilihanPemulangan(config.kategori);
            return;
        }

        try {
            await apiFetch("/applications/pemulangan", {
                method: "POST",
                body: bersihkan({
                    file_id: jilid.apiId,
                    tarikh_pemulangan: document.getElementById(config.tarikh).value,
                    catatan_pemohon: document.getElementById(config.catatan).value.trim()
                })
            });
            form.reset();
            document.getElementById(config.noFail).value = "";
            document.getElementById(config.jilid).value = "";
            await muatSemua();
            alert("Permohonan pemulangan berjaya dihantar untuk pengesahan Pentadbir.");
        } catch (e) {
            alert("Permohonan gagal dihantar:\n" + e.message);
        }
    };

    /* ==========================================
       13. PEMINDAHAN FAIL
    ========================================== */

    window.hantarPermohonanPemindahan = async function (event) {
        event?.preventDefault();
        const form = document.getElementById("formPemindahanFail");
        if (!form || !form.reportValidity()) return;

        if (!rekodPemindahanDipilih) {
            alert("Sila pilih fail atau jilid terlebih dahulu.");
            return;
        }

        const nilai = id => document.getElementById(id)?.value.trim() || "";

        try {
            await apiFetch("/applications/pemindahan", {
                method: "POST",
                body: bersihkan({
                    file_id: rekodPemindahanDipilih.apiId,
                    lokasi_baharu: nilai("pemindahanLokasiBaharu"),
                    status_rekod: nilai("pemindahanStatusRekod"),
                    tarikh_tindakan_akhir: nilai("pemindahanTarikhTindakanAkhir"),
                    sebab_pemindahan: nilai("pemindahanSebab"),
                    catatan: nilai("pemindahanCatatan")
                })
            });
            form.reset();
            rekodPemindahanDipilih = null;
            await muatSemua();
            alert("Permohonan pemindahan berjaya dihantar untuk pengesahan Pentadbir.");
        } catch (e) {
            alert("Permohonan gagal dihantar:\n" + e.message);
        }
    };

    /* ==========================================
       14. PENGESAHAN (lulus / tolak)
    ========================================== */

    window.tindakanPengesahan = async function (statusBaharu) {
        const ralat = document.getElementById("approvalValidation");
        if (typeof permohonanAktifId === "undefined" || !permohonanAktifId) {
            alert("Tiada permohonan dipilih.");
            return;
        }

        const p = cache.permohonan.find(x => x.id === permohonanAktifId);
        if (!p) { alert("Permohonan tidak dijumpai."); return; }

        const catatan = (document.getElementById("approvalRemarks")?.value || "").trim();
        const lulus = statusBaharu === "Diluluskan";
        let mesej;

        try {
            if (lulus) {
                const noFail = (document.getElementById("approvalNoFail")?.value || "").trim();
                if (p.jenisAsal === "pembukaan-fail" && !noFail) {
                    ralat.textContent = "Sila masukkan No. Fail sebelum meluluskan permohonan.";
                    return;
                }
                const res = await apiFetch("/applications/" + p.apiId + "/approve", {
                    method: "POST",
                    body: { no_fail: noFail || null }
                });
                mesej = (res && res.message) || "Permohonan berjaya diluluskan.";
            } else {
                if (!catatan) {
                    ralat.textContent = "Sila masukkan sebab penolakan sebelum meneruskan.";
                    return;
                }
                const res = await apiFetch("/applications/" + p.apiId + "/reject", {
                    method: "POST",
                    body: { catatan_pelulus: catatan }
                });
                mesej = (res && res.message) || "Permohonan telah ditolak.";
            }
        } catch (e) {
            ralat.textContent = e.message;
            return;
        }

        await muatSemua();
        tutupModalPengesahan();
        alert(mesej);
    };

    /* ==========================================
       15. DASHBOARD: AUDIT TRAIL SEBENAR
    ========================================== */

    const JENIS_LABEL = {
        "pembukaan-fail": "Pembukaan Fail",
        "pembukaan-jilid": "Pembukaan Jilid Baharu",
        "pinjaman-fail": "Pinjaman Fail",
        "pengemaskinian-fail": "Pengemaskinian Fail",
        "pemulangan-fail": "Pemulangan Fail",
        "pemindahan-fail": "Pemindahan Fail",
        "penutupan-fail": "Penutupan Fail"
    };

    window.bukaAuditTrailDashboard = async function (failId, noFail, jilid) {
        const rekod = dapatkanSemuaRekodDashboard().find(item =>
            String(item.failId) === String(failId) &&
            String(item.noFail) === String(noFail) &&
            String(item.jilid) === String(jilid)
        );
        if (!rekod) return;

        const modal = document.getElementById("dashboardAuditModal");
        const info = document.getElementById("dashboardAuditFileInfo");
        const tbody = document.getElementById("dashboardAuditTableBody");
        if (!modal || !info || !tbody) return;

        const title = document.getElementById("dashboardAuditTitle");
        const subtitle = document.getElementById("dashboardAuditSubtitle");
        if (title) title.textContent = "Audit Trail — " + rekod.noFail;
        if (subtitle) subtitle.textContent = (rekod.tajuk || "-") + " · Jilid " + rekod.jilid;

        info.innerHTML = `
            <div class="jp-form-grid">
                <div class="field"><label>No. Fail</label><input readonly value="${escapeHTML(rekod.noFail)}"></div>
                <div class="field"><label>Tajuk Fail</label><input readonly value="${escapeHTML(rekod.tajuk)}"></div>
                <div class="field"><label>Bahagian</label><input readonly value="${escapeHTML(rekod.bahagian || "-")}"></div>
                <div class="field"><label>Jilid</label><input readonly value="${escapeHTML(rekod.jilid)}"></div>
                <div class="field"><label>Status Jilid</label><input readonly value="${escapeHTML(rekod.statusJilid)}"></div>
                <div class="field"><label>Status Pinjaman</label><input readonly value="${escapeHTML(rekod.statusPinjaman)}"></div>
            </div>`;

        tbody.innerHTML = '<tr><td colspan="5" class="muted">Memuatkan audit trail...</td></tr>';
        if (!modal.open) modal.showModal();

        try {
            const res = await apiFetch("/files/" + rekod.apiId + "/audit-trail");
            const peristiwa = [];

            (res.audit_logs || []).forEach(log => peristiwa.push({
                t: log.created_at,
                tindakan: log.description || log.action || "Tindakan sistem",
                pengguna: log.user || "-",
                disahkan: "-",
                status: log.action || "Direkodkan"
            }));

            (res.data || []).forEach(a => {
                const modul = (JENIS_LABEL[a.jenis_permohonan] || a.jenis_permohonan) +
                    (a.jilid_no ? " (Jilid " + a.jilid_no + ")" : "");
                if (a.submitted_at) peristiwa.push({
                    t: a.submitted_at, tindakan: "Permohonan dihantar — " + modul,
                    pengguna: a.pemohon || "-", disahkan: "-", status: "Permohonan diterima"
                });
                if (a.decided_at) peristiwa.push({
                    t: a.decided_at, tindakan: modul + " — keputusan pengesahan",
                    pengguna: a.pemohon || "-", disahkan: a.pelulus || "-", status: a.status
                });
                if (a.returned_at) peristiwa.push({
                    t: a.returned_at, tindakan: "Fail dipulangkan — " + modul,
                    pengguna: a.pemohon || "-", disahkan: a.pelulus || "-", status: "Dipulangkan"
                });
            });
            peristiwa.sort((x, y) => String(y.t).localeCompare(String(x.t)));

            if (peristiwa.length) {
                paparPagination(tbody, peristiwa, "audit-trail", e => `
                    <tr>
                        <td>${escapeHTML(formatTarikh(e.t))}</td>
                        <td>${escapeHTML(e.tindakan)}</td>
                        <td>${escapeHTML(e.pengguna)}</td>
                        <td>${escapeHTML(e.disahkan)}</td>
                        <td>${escapeHTML(e.status)}</td>
                    </tr>`);
            } else {
                tbody.innerHTML = '<tr><td colspan="5" class="muted">Belum ada rekod permohonan, pengesahan atau pergerakan untuk jilid ini.</td></tr>';
            }
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="5" class="muted">Gagal memuat audit trail: ' + escapeHTML(e.message) + '</td></tr>';
        }
    };

    /* ==========================================
       16. PENGURUSAN PENGGUNA
    ========================================== */

    function suntikMedanNoStaf() {
        const tambah = document.getElementById("penggunaNama")?.closest(".field");
        if (tambah && !document.getElementById("penggunaNoStaf")) {
            tambah.insertAdjacentHTML("afterend",
                '<div class="field"><label for="penggunaNoStaf">No. Staf *</label><input id="penggunaNoStaf" required></div>');
        }
        const edit = document.getElementById("editPenggunaNama")?.closest(".field");
        if (edit && !document.getElementById("editPenggunaNoStaf")) {
            edit.insertAdjacentHTML("afterend",
                '<div class="field"><label for="editPenggunaNoStaf">No. Staf *</label><input id="editPenggunaNoStaf" required></div>');
        }
    }

    function nilaiBorang(id) {
        return document.getElementById(id)?.value.trim() || "";
    }

    window.daftarPenggunaBaharu = async function (event) {
        event.preventDefault();
        const form = event.currentTarget || document.getElementById("formTambahPengguna");
        try {
            await apiFetch("/users", {
                method: "POST",
                body: {
                    name: nilaiBorang("penggunaNama"),
                    staff_no: nilaiBorang("penggunaNoStaf"),
                    no_kp: nilaiBorang("penggunaNoKP") || null,
                    email: nilaiBorang("penggunaEmel"),
                    telefon: nilaiBorang("penggunaTelefon") || null,
                    department: nilaiBorang("penggunaBahagian") || null,
                    position: nilaiBorang("penggunaJawatan") || null,
                    role: nilaiBorang("penggunaPeranan"),
                    clearance_level: nilaiBorang("penggunaTarafFail") || "Terbuka",
                    is_active: nilaiBorang("penggunaStatus") !== "Tidak Aktif"
                }
            });
            form.reset();
            const taraf = document.getElementById("penggunaTarafFail");
            if (taraf) taraf.value = "Terbuka";
            await muatSemua();
            alert("Pengguna berjaya didaftarkan.");
        } catch (e) {
            alert("Pendaftaran gagal:\n" + e.message);
        }
    };

    async function kemaskiniPengguna(id, body, mesejBerjaya) {
        try {
            const pengguna = cache.pengguna.find(u => u.id === String(id));
            if (!pengguna) throw new Error("Rekod pengguna tidak dijumpai.");
            await apiFetch("/users/" + pengguna.apiId, { method: "PUT", body });
            await muatSemua();
            alert(mesejBerjaya);
            return true;
        } catch (e) {
            alert("Kemaskini gagal:\n" + e.message);
            return false;
        }
    }

    window.simpanTarafFailPengguna = async function () {
        const id = document.getElementById("editPenggunaId")?.value;
        const taraf = document.getElementById("editPenggunaTarafFail")?.value;
        if (!PILIHAN_TARAF_FAIL.includes(taraf)) { alert("Taraf Fail tidak sah."); return; }
        await kemaskiniPengguna(id, { clearance_level: taraf }, "Taraf Fail pengguna berjaya dikemaskini.");
    };

    // Borang edit asal menyimpan ke localStorage melalui fungsi tanpa nama,
    // maka ia dipintas pada fasa capture.
    document.addEventListener("submit", async function (event) {
        if (!event.target || event.target.id !== "formEditPengguna") return;
        event.preventDefault();
        event.stopImmediatePropagation();

        const noStaf = nilaiBorang("editPenggunaNoStaf");
        const body = {
            name: nilaiBorang("editPenggunaNama"),
            no_kp: nilaiBorang("editPenggunaNoKP") || null,
            email: nilaiBorang("editPenggunaEmel"),
            telefon: nilaiBorang("editPenggunaTelefon") || null,
            department: nilaiBorang("editPenggunaBahagian") || null,
            position: nilaiBorang("editPenggunaJawatan") || null,
            role: nilaiBorang("editPenggunaPeranan"),
            clearance_level: nilaiBorang("editPenggunaTarafFail") || "Terbuka",
            is_active: nilaiBorang("editPenggunaStatus") !== "Tidak Aktif"
        };
        if (noStaf) body.staff_no = noStaf;

        const berjaya = await kemaskiniPengguna(
            nilaiBorang("editPenggunaId"), body, "Maklumat pengguna berjaya dikemaskini."
        );
        if (berjaya) document.getElementById("modalEditPengguna")?.close();
    }, true);

    // Isi No. Staf apabila popup edit dibuka.
    const bukaEditAsal = window.bukaEditPengguna;
    window.bukaEditPengguna = function (id) {
        suntikMedanNoStaf();
        if (typeof bukaEditAsal === "function") bukaEditAsal(id);
        const pengguna = cache.pengguna.find(u => u.id === String(id));
        const medan = document.getElementById("editPenggunaNoStaf");
        if (medan && pengguna) medan.value = pengguna.noStaf || "";
    };

    /* ==========================================
       17. LOG KELUAR & PERKARA KECIL UI
    ========================================== */
document.addEventListener("click", function (event) {
    const button = event.target.closest("#sidebar-logout");

    if (!button) return;

    event.preventDefault();
    event.stopPropagation();

    window.efailLogout();
}, true);

    function sembunyikanButangDemo() {
        document.querySelectorAll('.demo-role-control, [onclick*="resetSemuaDataDemo"]').forEach(el => {
            el.style.display = "none";
        });
    }

    /* ==========================================
       18. MULA
    ========================================== */

    // Buang data demo lama supaya tidak bercampur dengan pangkalan data.
    ["efailFailUmum", "efailFailPeribadi", "efailJilidUmum", "efailJilidPeribadi",
     "efailJilid", "efailUsers", "efailRequests", "efailAuditTrail"
    ].forEach(k => localStorage.removeItem(k));

    async function mula() {
        suntikMedanNoStaf();
        sembunyikanButangDemo();

        if (!getToken()) { paparLogMasuk(); return; }

        try {
            const peranLama = localStorage.getItem("efail_demo_role") || "";
           const pengguna = await apiFetch("/user");
simpanProfil(pengguna);

// Isi maklumat pemohon selepas profil Laravel tersedia.
if (typeof window.isiMaklumatPemohonDalamBorang === "function") {
    document.querySelectorAll(
        "#formPendaftaran, #formPendaftaranPeribadi"
    ).forEach(form => {
        window.isiMaklumatPemohonDalamBorang(form);
    });
}
            sessionStorage.removeItem("efail_role_reload");
        } catch (e) {
            if (e.message === "Sesi tamat.") return;
            console.error("e-FAIL API:", e);
            banner("Gagal mendapatkan profil: " + e.message);
        }

        await muatSemua();
    }

    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", mula);
    else mula();

    window.efailApi = { apiFetch, muatSemua, cache };
})();
