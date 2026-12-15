/* SENARAI FAIL PERIBADI
   Jadual carian dan tindakan terus kepada popup sedia ada.
*/
(function () {
    "use strict";

    const ID = {
        tbody: "tbodySenaraiFailPeribadi",
        carian: "carianSenaraiFailPeribadi",
        bahagian: "filterBahagianSenaraiFailPeribadi",
        kosong: "senaraiFailPeribadiKosong",
        jumlah: "jumlahSenaraiFailPeribadi"
    };

    let hasilSenaraiPeribadiSemasa = [];

    const TINDAKAN = [
        { label: "Naik Taraf", action: "naik-taraf" },
        { label: "Jilid Baharu", action: "jilid-baru" },
        { label: "Pemulangan", page: "pergerakan" },
        { label: "Pinjaman", action: "pinjaman" }
    ];

    function escapeHTML(value) {
        return String(value ?? "").replace(/[&<>"']/g, c => ({
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#39;"
        })[c]);
    }

    function paparJumlah(jumlah) {
        const elemen = document.getElementById(ID.jumlah);
        if (elemen) elemen.textContent = `${jumlah} rekod`;
    }

    function paparMesejKosong(mesej, hidden = false) {
        const elemen = document.getElementById(ID.kosong);

        if (elemen) {
            elemen.hidden = hidden;
            elemen.textContent = mesej;
        }
    }

    window.paparSenaraiFailPeribadi = function () {
        const tbody = document.getElementById(ID.tbody);
        if (!tbody) return;

        const kataKunci =
            document.getElementById(ID.carian)?.value || "";

        const bahagian =
            document.getElementById(ID.bahagian)?.value || "";

        // Jangan paparkan rekod sebelum pengguna menaip.
        if (!kataKunci.trim()) {
            hasilSenaraiPeribadiSemasa = [];
            tbody.innerHTML = "";
            paparJumlah(0);
            paparMesejKosong(
                "Taip nombor fail atau tajuk fail untuk mencari rekod."
            );
            return;
        }

        const hasil = typeof window.carianRekodFail === "function"
            ? window.carianRekodFail("peribadi", kataKunci, { bahagian })
            : [];

        hasilSenaraiPeribadiSemasa = hasil;

        tbody.innerHTML = hasil.map((item, index) => `
            <tr>
                <td>${escapeHTML(item.noFail)}</td>
                <td>${escapeHTML(item.tajuk)}</td>
                <td>${escapeHTML(item.peringkat)}</td>
                <td>${escapeHTML(item.lokasi || item.keteranganLokasi)}</td>
                <td>${escapeHTML(item.jilid)}</td>
                <td>
                    <div class="senarai-tindakan">
                        ${TINDAKAN.map(t => {
                            if (t.page) {
                                return `
                                    <button
                                        type="button"
                                        class="button button--light button--small"
                                        data-senarai-page="${t.page}">
                                        ${t.label}
                                    </button>
                                `;
                            }

                            return `
                                <button
                                    type="button"
                                    class="button button--light button--small"
                                    data-senarai-action="${t.action}"
                                    data-senarai-index="${index}">
                                    ${t.label}
                                </button>
                            `;
                        }).join("")}
                    </div>
                </td>
            </tr>
        `).join("");

        paparJumlah(hasil.length);

        paparMesejKosong(
            hasil.length ? "" : "Tiada rekod fail peribadi dijumpai.",
            hasil.length > 0
        );
    };

    // Buka popup berdasarkan rekod yang dipilih.
    function bukaTindakanFail(item, tindakan) {
        if (!item) return;

        const kategori = "peribadi";
        const failId = item.idFail || item.failId || item.id;
        const jilid = Number(item.jilid) || 1;

        switch (tindakan) {
            case "naik-taraf": {
                if (
                    typeof isiBorangNaikTaraf !== "function" ||
                    typeof senaraiPilihanNaikTaraf === "undefined"
                ) {
                    alert("Fungsi popup Naik Taraf tidak tersedia.");
                    return;
                }

                const rekod = {
                    ...item,
                    failId,
                    noFail: item.noFail || "",
                    tajuk: item.tajuk || "",
                    jilid,
                    kategori,
                    peringkat: item.peringkat || item.taraf || "",
                    lokasi: item.lokasi || item.keteranganLokasi || "",
                    keterangan:
                        item.keteranganFail ||
                        item.keterangan ||
                        item.deskripsi ||
                        ""
                };

                // Simpan rekod supaya fungsi submit sedia ada dapat mencarinya.
                senaraiPilihanNaikTaraf[kategori] = [rekod];

                isiBorangNaikTaraf(rekod, kategori);
                break;
            }

            case "jilid-baru": {
                if (typeof bukaBorangJilid !== "function") {
                    alert("Fungsi popup Jilid Baharu tidak tersedia.");
                    return;
                }

                if (!item.id) {
                    alert("ID fail tidak dijumpai untuk membuka borang Jilid Baharu.");
                    return;
                }

                bukaBorangJilid(item.id, kategori);
                break;
            }

            case "pinjaman": {
                if (
                    typeof dapatkanPilihanPinjaman !== "function" ||
                    typeof bukaBorangPinjaman !== "function" ||
                    typeof senaraiPilihanPinjaman === "undefined"
                ) {
                    alert("Fungsi popup Pinjaman tidak tersedia.");
                    return;
                }

                const pilihan = dapatkanPilihanPinjaman(kategori);

                const index = pilihan.findIndex(p =>
                    String(p.failId) === String(failId) &&
                    Number(p.jilid) === jilid
                );

                if (index === -1) {
                    alert("Fail atau jilid ini tidak tersedia untuk pinjaman.");
                    return;
                }

                senaraiPilihanPinjaman[kategori] = pilihan;
                bukaBorangPinjaman(index, kategori);
                break;
            }
        }
    }

    // Event delegation untuk butang tindakan dan navigasi Pemulangan.
   document.addEventListener("click", function (event) {
    const button = event.target.closest(
        "[data-senarai-page], [data-senarai-action]"
    );

    if (!button || !button.closest("#tbodySenaraiFailPeribadi")) return;

        // Pemulangan: kekalkan navigasi ke modul sedia ada.
        if (button.dataset.senaraiPage) {
            const halaman = button.dataset.senaraiPage;

            if (typeof window.showPage === "function") {
                window.showPage(halaman);
            }

            return;
        }

        // Tindakan popup.
        const index = Number(button.dataset.senaraiIndex);
        const item = hasilSenaraiPeribadiSemasa[index];

        bukaTindakanFail(item, button.dataset.senaraiAction);
    });

    function mula() {
        document.getElementById(ID.carian)
            ?.addEventListener("input", window.paparSenaraiFailPeribadi);

        document.getElementById(ID.bahagian)
            ?.addEventListener("change", window.paparSenaraiFailPeribadi);

        window.paparSenaraiFailPeribadi();
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", mula);
    } else {
        mula();
    }
})();