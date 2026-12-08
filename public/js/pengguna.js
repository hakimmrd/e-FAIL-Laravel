/* MODULE: PENGURUSAN PENGGUNA
   Rekod hanya dipaparkan selepas didaftarkan melalui borang Tambah Pengguna. */
const PILIHAN_TARAF_FAIL = ["Terbuka", "Terhad", "Sulit", "Rahsia", "Rahsia Besar"];

function pastikanMedanTarafFailPengguna() {
    const binaMedan = (id, wajib) => {
        const pilihan = (wajib ? [] : ['<option value="">Pilih Taraf Fail</option>'])
            .concat(PILIHAN_TARAF_FAIL.map(taraf => `<option value="${taraf}">${taraf}</option>`))
            .join("");
        const medan = document.createElement("div");
        medan.className = "field";
        medan.innerHTML = `<label for="${id}">Taraf Fail${wajib ? " *" : ""}</label><select id="${id}" ${wajib ? "required" : ""}>${pilihan}</select>`;
        return medan;
    };

    const tambahForm = document.getElementById("formTambahPengguna");
    const bahagianTambah = document.getElementById("penggunaBahagian")?.closest(".field");
    if (tambahForm && bahagianTambah && !document.getElementById("penggunaTarafFail")) {
        bahagianTambah.after(binaMedan("penggunaTarafFail", true));
        document.getElementById("penggunaTarafFail").value = "Terbuka";
    }

    const editForm = document.getElementById("formEditPengguna");
    const bahagianEdit = document.getElementById("editPenggunaBahagian")?.closest(".field");
    if (editForm && bahagianEdit && !document.getElementById("editPenggunaTarafFail")) {
        bahagianEdit.after(binaMedan("editPenggunaTarafFail", false));
    }

    const jadual = document.getElementById("senaraiPenggunaBody")?.closest("table");
    const kepala = jadual?.querySelector("thead tr");
    if (kepala && !kepala.querySelector("[data-user-taraf-fail]")) {
        const lajurPeranan = Array.from(kepala.cells).find(sel => sel.textContent.trim().toUpperCase() === "PERANAN");
        const th = document.createElement("th");
        th.textContent = "TARAF FAIL";
        th.dataset.userTarafFail = "true";
        if (lajurPeranan) kepala.insertBefore(th, lajurPeranan);
        else kepala.append(th);
    }
}

function paparSenaraiPengguna() {
    const tbody = document.getElementById("senaraiPenggunaBody");
    if (!tbody) return;

    const senarai = dapatkanSenaraiPengguna();

    const render = item => `<tr>
        <td><b>${escapeHTML(item.nama)}</b><div class="muted">${escapeHTML(item.emel)}</div></td>
        <td>${escapeHTML(item.jawatan || "-")}</td>
        <td>${escapeHTML(item.bahagian || "-")}</td>
        <td>${escapeHTML(item.tarafFail || "Terbuka")}</td>
        <td>${escapeHTML(item.peranan || "-")}</td>
        <td><span class="pill ${item.status === "Aktif" ? "pill--green" : ""}">${escapeHTML(item.status || "Aktif")}</span></td>
        <td><button type="button" class="text-link" data-edit-pengguna="${escapeHTML(item.id)}" onclick="bukaEditPengguna(this.dataset.editPengguna)"><i class="bi bi-pencil-square"></i> Edit</button></td>
    </tr>`;

    paparPagination(tbody, senarai, "pengguna", render);

    const jumlah = document.getElementById("jumlahPengguna");
    if (jumlah) jumlah.textContent = senarai.length + " Pengguna";
}

function bukaEditPengguna(id) {
    const pengguna = dapatkanSenaraiPengguna().find(item => String(item.id) === String(id));
    const modalElement = document.getElementById("modalEditPengguna");
    if (!pengguna || !modalElement) {
        alert("Rekod pengguna tidak dijumpai.");
        return;
    }

    document.getElementById("editPenggunaId").value = pengguna.id;
    document.getElementById("editPenggunaNama").value = pengguna.nama || "";
    document.getElementById("editPenggunaNoKP").value = pengguna.noKP || "";
    document.getElementById("editPenggunaEmel").value = pengguna.emel || "";
    document.getElementById("editPenggunaTelefon").value = pengguna.telefon || "";
    document.getElementById("editPenggunaJawatan").value = pengguna.jawatan || "";
    document.getElementById("editPenggunaTarafFail").value = pengguna.taraf_fail || "Terbuka";

    const bahagianSelect = document.getElementById("editPenggunaBahagian");
    const bahagian = pengguna.bahagian || "";
    if (bahagian && !Array.from(bahagianSelect.options).some(option => option.value === bahagian)) {
        bahagianSelect.add(new Option(bahagian, bahagian));
    }
    bahagianSelect.value = bahagian;

    document.getElementById("editPenggunaTarafFail").value = pengguna.tarafFail || "Terbuka";
    document.getElementById("editPenggunaPeranan").value = pengguna.peranan || "";
    document.getElementById("editPenggunaStatus").value = pengguna.status || "Aktif";

    if (typeof modalElement.showModal === "function") modalElement.showModal();
    else modalElement.setAttribute("open", "");
}

function simpanTarafFailPengguna() {
    const id = document.getElementById("editPenggunaId")?.value;
    const tarafFail = document.getElementById("editPenggunaTarafFail")?.value;
    const senarai = dapatkanSenaraiPengguna();
    const indeks = senarai.findIndex(item => String(item.id) === String(id));

    if (indeks < 0 || !PILIHAN_TARAF_FAIL.includes(tarafFail)) {
        alert("Pengguna atau Taraf Fail tidak sah.");
        return;
    }

    senarai[indeks] = { ...senarai[indeks], tarafFail };
    if (!simpanSenaraiPengguna(senarai)) {
        alert("Taraf Fail gagal disimpan.");
        return;
    }

    paparSenaraiPengguna();
    alert("Taraf Fail pengguna berjaya dikemaskini.");
}


function daftarPenggunaBaharu(event) {
    event.preventDefault();
    const pengguna = {
        id: "USR-" + Date.now(),
        nama: document.getElementById("penggunaNama").value.trim(),
        noKP: document.getElementById("penggunaNoKP").value.trim(),
        emel: document.getElementById("penggunaEmel").value.trim(),
        jawatan: document.getElementById("penggunaJawatan").value.trim(),
        telefon: document.getElementById("penggunaTelefon").value.trim(),
        bahagian: document.getElementById("penggunaBahagian").value,
        tarafFail: document.getElementById("penggunaTarafFail").value,
        peranan: document.getElementById("penggunaPeranan").value,
        status: document.getElementById("penggunaStatus").value,
        tarikhDaftar: new Date().toLocaleString("ms-MY")
    };
    if (!simpanPengguna(pengguna)) return;
    document.getElementById("formTambahPengguna").reset();
    paparSenaraiPengguna();
    alert("Pengguna berjaya didaftarkan.");
}


document.addEventListener("DOMContentLoaded", function () {
    pastikanMedanTarafFailPengguna();
    document.getElementById("formTambahPengguna")?.addEventListener("submit", daftarPenggunaBaharu);

    const formEdit = document.getElementById("formEditPengguna");
    document.getElementById("simpanTarafFailPengguna")?.addEventListener("click", simpanTarafFailPengguna);

    // SIMPAN PERUBAHAN PENGGUNA.
    formEdit?.addEventListener("submit", function (event) {
        event.preventDefault();

        const id = document.getElementById("editPenggunaId").value;
        const senarai = dapatkanSenaraiPengguna();
        const indeks = senarai.findIndex(item => String(item.id) === String(id));

        if (indeks < 0) {
            alert("Rekod pengguna tidak dijumpai.");
            return;
        }

        senarai[indeks] = {
            ...senarai[indeks],
            nama: document.getElementById("editPenggunaNama").value.trim(),
            noKP: document.getElementById("editPenggunaNoKP").value.trim(),
            emel: document.getElementById("editPenggunaEmel").value.trim(),
            telefon: document.getElementById("editPenggunaTelefon").value.trim(),
            jawatan: document.getElementById("editPenggunaJawatan").value.trim(),
            bahagian: document.getElementById("editPenggunaBahagian").value,
            tarafFail: document.getElementById("editPenggunaTarafFail").value || "Terbuka",
            peranan: document.getElementById("editPenggunaPeranan").value,
            status: document.getElementById("editPenggunaStatus").value
        };

        if (!simpanSenaraiPengguna(senarai)) {
            alert("Perubahan gagal disimpan.");
            return;
        }

        document.getElementById("modalEditPengguna").close();
        paparSenaraiPengguna();
        alert("Maklumat pengguna berjaya dikemaskini.");
    });

    paparSenaraiPengguna();
});

