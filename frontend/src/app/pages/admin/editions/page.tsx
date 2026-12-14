"use client";

import { useCallback, useEffect, useState } from "react";
import { CalendarRange, CheckCircle2, Lock, Pencil, Play, Plus, RefreshCw, Trash2, Users } from "lucide-react";
import GoldCard from "../../../../components/dashboard/GoldCard";
import { GoldButton } from "../../../../components/ui/GoldButton";
import ActionModal from "../../../../components/ui/ActionModal";
import StatusToast from "../../../../components/ui/StatusToast";
import { getParticipantAuthSession } from "../../../../lib/auth-storage";
import { getReadableApiError } from "../../../../lib/api";
import { createEdition, deleteEdition, fetchEditionRegistrations, fetchEditions, updateEdition, type CompetitionEdition, type EditionRegistrationRow, type EditionStatus } from "../../../../lib/competition-edition-api";

const statusLabel: Record<EditionStatus, string> = {
  draft: "Draft", registration_open: "Pendaftaran Dibuka", registration_closed: "Pendaftaran Ditutup",
  ongoing: "Sedang Berlangsung", completed: "Selesai", archived: "Diarsipkan",
};

export default function CompetitionEditionsPage() {
  const [items, setItems] = useState<CompetitionEdition[]>([]);
  const [year, setYear] = useState(new Date().getFullYear() + 1);
  const [loading, setLoading] = useState(true);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [message, setMessage] = useState("");
  const [messageTone, setMessageTone] = useState<"success" | "error">("success");
  const notify = useCallback((text: string, tone: "success" | "error") => { setMessageTone(tone); setMessage(text); }, []);
  const [recapEdition, setRecapEdition] = useState<CompetitionEdition | null>(null);
  const [recapRows, setRecapRows] = useState<EditionRegistrationRow[]>([]);
  const [dialog, setDialog] = useState<{ type: "delete" | "reopen" | "note"; item: CompetitionEdition; reason: string } | null>(null);
  const [dialogError, setDialogError] = useState("");

  const token = () => getParticipantAuthSession()?.token ?? "";
  const load = useCallback(async () => {
    setLoading(true);
    try { setItems((await fetchEditions(token())).data); }
    catch (error) { notify(getReadableApiError(error), "error"); }
    finally { setLoading(false); }
  }, [notify]);

  useEffect(() => { void Promise.resolve().then(load); }, [load]);

  async function addEdition() {
    try {
      setMessage("");
      await createEdition(token(), { year });
      notify(`Edisi ${year} berhasil dibuat sebagai draft.`, "success");
      setYear((value) => value + 1);
      await load();
    } catch (error) { notify(getReadableApiError(error), "error"); }
  }

  async function change(item: CompetitionEdition, body: Partial<CompetitionEdition>) {
    setBusyId(item.id);
    try {
      setMessage("");
      await updateEdition(token(), item.id, body);
      notify("Pengaturan edisi berhasil diperbarui.", "success");
      await load();
    } catch (error) { notify(getReadableApiError(error), "error"); }
    finally { setBusyId(null); }
  }

  async function removeEdition(item: CompetitionEdition, confirmation: string) {
    if (confirmation !== "ya saya yakin" || busyId !== null) return;
    if (item.is_active) {
      setDialogError("Edisi aktif tidak dapat dihapus. Jadikan edisi lain aktif terlebih dahulu.");
      return;
    }

    setBusyId(item.id);
    try {
      setMessage("");
      await deleteEdition(token(), item.id, confirmation);
      if (recapEdition?.id === item.id) {
        setRecapEdition(null);
        setRecapRows([]);
      }
      notify(`Edisi ${item.year} berhasil dihapus.`, "success");
      setDialog(null);
      setDialogError("");
      await load();
    } catch (error) {
      setDialogError(getReadableApiError(error));
    } finally {
      setBusyId(null);
    }
  }

  function reopen(item: CompetitionEdition) {
    const isNewEdition = item.status === "draft";
    const defaultReason = isNewEdition
      ? `Pembukaan pendaftaran baru untuk Edisi ${item.year}.`
      : `Perpanjangan waktu pendaftaran Edisi ${item.year}.`;
    if (isNewEdition) {
      void change(item, { status: "registration_open", registration_reopen_reason: defaultReason, is_active: true });
      return;
    }
    setDialog({ type: "reopen", item, reason: defaultReason });
  }

  function confirmDialogAction() {
    if (!dialog || busyId !== null) return;
    const { type, item, reason } = dialog;
    if (type === "delete") {
      if (reason === "ya saya yakin") void removeEdition(item, reason);
      return;
    }
    setDialog(null);
    if (type === "note") {
      void change(item, { registration_reopen_reason: reason.trim() || null });
      return;
    }
    void change(item, {
      status: "registration_open",
      registration_reopen_reason: reason.trim() || `Perpanjangan waktu pendaftaran Edisi ${item.year}.`,
      is_active: true,
    });
  }

  async function showRecap(item: CompetitionEdition) {
    setBusyId(item.id);
    try {
      const response = await fetchEditionRegistrations(token(), item.id);
      setRecapEdition(response.edition);
      setRecapRows(response.data);
    } catch (error) { notify(getReadableApiError(error), "error"); }
    finally { setBusyId(null); }
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold" style={{ color: "#C8A24D", fontFamily: "var(--font-cinzel)" }}>Edisi Lomba</h1>
        <p className="text-sm mt-1" style={{ color: "#A3A3A3" }}>Buat tahun lomba baru tanpa menghapus riwayat tahun sebelumnya.</p>
      </div>

      <GoldCard>
        <div className="flex flex-wrap items-end gap-3">
          <label className="flex-1 min-w-56 text-sm" style={{ color: "#F5E6C8" }}>
            Tahun edisi baru
            <input type="number" min={2020} max={2100} value={year} onChange={(e) => setYear(Number(e.target.value))}
              className="mt-2 w-full rounded-xl px-4 py-3 outline-none" style={{ background: "#101010", border: "1px solid rgba(212,175,55,.35)", color: "white" }} />
          </label>
          <GoldButton onClick={addEdition}><Plus size={16} /> Buat Edisi</GoldButton>
        </div>
      </GoldCard>

      <StatusToast message={message} tone={messageTone} onClose={() => setMessage("")} />
      {loading ? <p style={{ color: "#A3A3A3" }}>Memuat edisi...</p> : (
        <div className="grid gap-5 xl:grid-cols-2">
          {items.map((item) => (
            <GoldCard key={item.id} glow={item.is_active}>
              <div className="flex items-start justify-between gap-3">
                <div>
                  <div className="flex items-center gap-2"><CalendarRange size={19} color="#C8A24D" /><h2 className="font-bold" style={{ color: "#F5E6C8" }}>{item.name}</h2></div>
                  <p className="text-xs mt-2" style={{ color: item.registration_is_open ? "#4ade80" : "#A3A3A3" }}>{statusLabel[item.status]}{item.is_active ? " • Edisi aktif" : ""}</p>
                </div>
                {item.is_active && <CheckCircle2 size={22} color="#4ade80" />}
              </div>
              <div className="grid grid-cols-3 gap-3 my-5">
                <Stat label="Total" value={item.counts?.total ?? 0} />
                <Stat label="Submit" value={item.counts?.submitted ?? 0} />
                <Stat label="Draft" value={item.counts?.draft ?? 0} />
              </div>
              <div className="flex flex-wrap gap-2">
                <GoldButton size="sm" variant="outline" disabled={busyId === item.id} onClick={() => void showRecap(item)}><Users size={14} /> Lihat Rekap</GoldButton>
                {!item.is_active && <GoldButton size="sm" variant="outline" disabled={busyId === item.id} onClick={() => void change(item, { is_active: true })}><Play size={14} /> Jadikan Aktif</GoldButton>}
                {item.status !== "registration_open" && <GoldButton size="sm" disabled={busyId === item.id} onClick={() => reopen(item)}><RefreshCw size={14} /> {item.status === "draft" ? "Buka Pendaftaran" : item.status === "archived" ? "Aktifkan & Buka" : "Buka Kembali"}</GoldButton>}
                {item.status === "registration_open" && <GoldButton size="sm" variant="outline" disabled={busyId === item.id} onClick={() => void change(item, { status: "registration_closed" })}><Lock size={14} /> Tutup Pendaftaran</GoldButton>}
                {item.status !== "archived" && <GoldButton size="sm" variant="ghost" disabled={busyId === item.id} onClick={() => void change(item, { status: "archived", is_active: false })}>Arsipkan</GoldButton>}
                {!item.is_active && <GoldButton size="sm" variant="ghost" className="text-red-400 hover:text-red-300" disabled={busyId === item.id} onClick={() => { setDialogError(""); setDialog({ type: "delete", item, reason: "" }); }}><Trash2 size={14} /> Hapus</GoldButton>}
              </div>
              <div className="mt-4 flex items-start gap-2">
                <p className="text-xs flex-1" style={{ color: "#A3A3A3" }}>
                  {item.registration_reopen_reason ? `Catatan: ${item.registration_reopen_reason}` : "Belum ada catatan pembukaan pendaftaran."}
                </p>
                <button
                  type="button"
                  className="inline-flex items-center gap-1 text-xs"
                  style={{ color: "#C8A24D" }}
                  onClick={() => setDialog({ type: "note", item, reason: item.registration_reopen_reason ?? "" })}
                >
                  <Pencil size={12} /> Ubah Catatan
                </button>
              </div>
            </GoldCard>
          ))}
        </div>
      )}

      {recapEdition && (
        <GoldCard>
          <div className="flex items-start justify-between gap-3 mb-5">
            <div><h2 className="font-bold" style={{ color: "#F5E6C8" }}>Rekap Peserta {recapEdition.year}</h2><p className="text-xs mt-1" style={{ color: "#A3A3A3" }}>{recapRows.length} akun memiliki pendaftaran pada edisi ini.</p></div>
            <button onClick={() => setRecapEdition(null)} className="text-sm" style={{ color: "#C8A24D" }}>Tutup</button>
          </div>
          {recapRows.length === 0 ? <div className="rounded-xl p-6 text-center" style={{ background: "#101010", color: "#A3A3A3" }}>Belum ada peserta yang mendaftar pada Edisi {recapEdition.year}.</div> : (
            <div className="overflow-x-auto"><table className="w-full text-sm">
              <thead><tr style={{ color: "#C8A24D", borderBottom: "1px solid rgba(212,175,55,.25)" }}><th className="text-left p-3">Peserta</th><th className="text-left p-3">Kategori</th><th className="text-left p-3">Nomor</th><th className="text-left p-3">Pendaftaran</th><th className="text-left p-3">Seleksi</th></tr></thead>
              <tbody>{recapRows.map((row) => <tr key={row.id} style={{ borderBottom: "1px solid rgba(255,255,255,.06)", color: "#E5E5E5" }}><td className="p-3"><p className="font-medium">{row.name}</p><p className="text-xs" style={{ color: "#888" }}>{row.email}</p></td><td className="p-3">{row.gender ?? "-"}</td><td className="p-3">{row.participant_code ?? row.audition_number ?? "-"}</td><td className="p-3">{row.status === "submitted" ? "Sudah submit" : "Draft"}</td><td className="p-3">{row.selection_status ?? "Belum diproses"}</td></tr>)}</tbody>
            </table></div>
          )}
        </GoldCard>
      )}

      <ActionModal
        open={Boolean(dialog)}
        title={dialog?.type === "delete" ? "Hapus Edisi Lomba" : dialog?.type === "note" ? `Catatan Edisi ${dialog.item.year}` : `Buka Kembali Edisi ${dialog?.item.year ?? ""}`}
        message={dialog?.type === "delete" ? `Apakah Anda yakin ingin menghapus edisi pemilihan ini?\n${dialog.item.name} (${dialog.item.year})\nTindakan ini tidak dapat dibatalkan. Edisi aktif atau yang memiliki pendaftaran dan histori tetap dilindungi oleh server.` : dialog?.type === "note" ? "Tambahkan atau perbarui catatan agar alasan perubahan status edisi terdokumentasi." : "Tuliskan alasan pembukaan kembali pendaftaran edisi ini."}
        confirmLabel={dialog?.type === "delete" ? "Hapus Edisi" : dialog?.type === "note" ? "Simpan Catatan" : "Buka Pendaftaran"}
        danger={dialog?.type === "delete"}
        inputLabel={dialog?.type === "delete" ? 'Ketik persis "ya saya yakin"' : dialog?.type === "reopen" ? "Alasan" : dialog?.type === "note" ? "Catatan" : undefined}
        inputType={dialog?.type === "delete" ? "text" : "textarea"}
        inputValue={dialog?.reason ?? ""}
        onInputChange={(reason) => setDialog((current) => current ? { ...current, reason } : current)}
        confirmDisabled={dialog?.type === "delete" && dialog.reason !== "ya saya yakin"}
        busy={busyId !== null}
        error={dialogError}
        onClose={() => { setDialog(null); setDialogError(""); }}
        onConfirm={confirmDialogAction}
      />
    </div>
  );
}

function Stat({ label, value }: { label: string; value: number }) {
  return <div className="rounded-xl p-3" style={{ background: "#101010", border: "1px solid rgba(212,175,55,.15)" }}><div className="flex items-center gap-1 text-xs" style={{ color: "#A3A3A3" }}><Users size={12} />{label}</div><p className="text-xl font-bold mt-1" style={{ color: "#F5D06F" }}>{value}</p></div>;
}
