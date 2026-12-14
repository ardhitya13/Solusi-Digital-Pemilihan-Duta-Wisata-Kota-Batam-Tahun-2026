"use client";

import { useEffect, useRef, useState } from "react";
import { Plus, Trash2 } from "lucide-react";
import GoldCard from "../../../../components/dashboard/GoldCard";
import { GoldButton } from "../../../../components/ui/GoldButton";
import ActionModal from "../../../../components/ui/ActionModal";
import StatusToast from "../../../../components/ui/StatusToast";
import { getParticipantAuthSession } from "../../../../lib/auth-storage";
import { getReadableApiError } from "../../../../lib/api";
import { fetchEditions, type CompetitionEdition } from "../../../../lib/competition-edition-api";
import { fetchAssessmentConfiguration, saveAssessmentCriteria, saveAssessmentWeights, saveAssessmentSchedule, type AssessmentConfiguration } from "../../../../lib/assessment-config-api";

const stages = ["Audition", "Pre Camp", "Camp", "Grand Final"] as const;
const labels: Record<string, string> = { Audition: "Audisi", "Pre Camp": "Pra Karantina", Camp: "Karantina", "Grand Final": "Grand Final" };
type DraftStage = { stage: string; assessment_mode: string; stage_weight: string };
type DraftCriterion = { criterion_key?: string; draft_key: string; criterion_name: string; criterion_weight: string };
const criterionDraft = (criteria: Array<{criterion_key?: string; criterion_name: string; criterion_weight: string}>, stageMode?: string | null): DraftCriterion[] =>
  criteria.length ? criteria.map((item, index) => ({...item, draft_key: item.criterion_key ?? `saved-${index}`}))
    : stageMode !== "notes" ? Array.from({length: 3}, (_, index) => ({draft_key: `initial-${index}`, criterion_name: "", criterion_weight: ""})) : [];
const hundredths = (raw: string): number | null => /^\d+(?:\.\d{1,2})?$/.test(raw.trim()) ? Math.round(Number(raw) * 100) : null;
const localDateTime = (iso: string) => new Intl.DateTimeFormat("sv-SE", {timeZone: "Asia/Jakarta", year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hourCycle: "h23"}).format(new Date(iso)).replace(" ", "T");
const wibIso = (local: string) => `${local}:00+07:00`;

export default function AssessmentConfigPage() {
  const [editions, setEditions] = useState<CompetitionEdition[]>([]);
  const [editionId, setEditionId] = useState<number | null>(null);
  const [config, setConfig] = useState<AssessmentConfiguration | null>(null);
  const [tab, setTab] = useState<"weights" | "criteria">("weights");
  const [stage, setStage] = useState<string>("Audition");
  const [weights, setWeights] = useState<DraftStage[]>([]);
  const [criteria, setCriteria] = useState<DraftCriterion[]>([]);
  const [schedule, setSchedule] = useState({start_at: "", end_at: ""});
  const [scheduleDirty, setScheduleDirty] = useState(false);
  const [dirty, setDirty] = useState(false);
  const [pendingAction, setPendingAction] = useState<(() => void) | null>(null);
  const [pendingCriterion, setPendingCriterion] = useState<DraftCriterion | null>(null);
  const [pendingMode, setPendingMode] = useState<{index: number; mode: string} | null>(null);
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const sequence = useRef(0);
  const nextDraftKey = useRef(0);
  const selectedStage = useRef<string>("Audition");
  const unsavedDialogRef = useRef<HTMLDivElement>(null);
  const token = () => getParticipantAuthSession()?.token ?? "";

  useEffect(() => {
    fetchEditions(token()).then(({data}) => { setEditions(data); setEditionId((current) => current ?? data.find((item) => item.is_active)?.id ?? null); })
      .catch((reason) => setError(getReadableApiError(reason))).finally(() => setLoading(false));
  }, []);
  useEffect(() => {
    if (editionId === null) return;
    const id = ++sequence.current;
    fetchAssessmentConfiguration(token(), editionId).then(({data}) => {
      if (id !== sequence.current) return;
      setConfig(data);
      setWeights(data.stages.map((item) => ({stage: item.stage, assessment_mode: item.assessment_mode ?? "numeric", stage_weight: item.stage_weight ?? ""})));
      const selected = data.stages.find((item) => item.stage === selectedStage.current);
      setCriteria(criterionDraft(selected?.criteria ?? [], selected?.assessment_mode));
      setSchedule({start_at: selected?.start_at ? localDateTime(selected.start_at) : "", end_at: selected?.end_at ? localDateTime(selected.end_at) : ""});
      setScheduleDirty(false);
      setDirty(false);
    }).catch((reason) => { if (id === sequence.current) setError(getReadableApiError(reason)); })
      .finally(() => { if (id === sequence.current) setLoading(false); });
  }, [editionId]);
  useEffect(() => { if (pendingAction) unsavedDialogRef.current?.querySelector<HTMLElement>("button")?.focus(); }, [pendingAction]);

  const activeStage = config?.stages.find((item) => item.stage === stage);
  const total = weights.reduce((sum, item) => sum + (item.assessment_mode === "notes" ? 0 : (hundredths(item.stage_weight) ?? 0)), 0);
  const criteriaTotal = criteria.reduce((sum, item) => sum + (hundredths(item.criterion_weight) ?? 0), 0);
  const validCriteria = criteria.length > 0 && criteriaTotal === 10000 && criteria.every((item) => item.criterion_name.trim() && (hundredths(item.criterion_weight) ?? 0) > 0)
    && new Set(criteria.map((item) => item.criterion_name.trim().toLocaleLowerCase("id-ID"))).size === criteria.length;
  const updateWeight = (index: number, patch: Partial<DraftStage>) => { setWeights((current) => current.map((item, i) => i === index ? {...item, ...patch} : item)); setDirty(true); };
  const updateCriterion = (index: number, patch: Partial<DraftCriterion>) => { setCriteria((current) => current.map((item, i) => i === index ? {...item, ...patch} : item)); setDirty(true); };
  const removeCriterion = (item: DraftCriterion) => { setCriteria((current) => current.filter((row) => row.draft_key !== item.draft_key)); setDirty(true); setPendingCriterion(null); };
  const requestLeave = (action: () => void) => {
    if (dirty || scheduleDirty) setPendingAction(() => action);
    else action();
  };
  const resetDraft = () => {
    if (!config) return;
    setWeights(config.stages.map((item) => ({stage: item.stage, assessment_mode: item.assessment_mode ?? "numeric", stage_weight: item.stage_weight ?? ""})));
    const selected = config.stages.find((item) => item.stage === stage);
    setCriteria(criterionDraft(selected?.criteria ?? [], selected?.assessment_mode));
    setSchedule({start_at: selected?.start_at ? localDateTime(selected.start_at) : "", end_at: selected?.end_at ? localDateTime(selected.end_at) : ""});
    setDirty(false); setScheduleDirty(false);
  };
  const selectStage = (next: string) => requestLeave(() => {
    selectedStage.current = next;
    setStage(next); const selected = config?.stages.find((item) => item.stage === next);
    setCriteria(criterionDraft(selected?.criteria ?? [], selected?.assessment_mode));
    setSchedule({start_at: selected?.start_at ? localDateTime(selected.start_at) : "", end_at: selected?.end_at ? localDateTime(selected.end_at) : ""});
    setDirty(false); setScheduleDirty(false);
  });
  const selectTab = (next: "weights" | "criteria") => requestLeave(() => { setTab(next); setDirty(false); });
  async function saveAllPending(): Promise<boolean> {
    if (!config || editionId === null) return false;
    if (dirty && (tab === "weights" ? total !== 10000 || weights.some((item) => item.assessment_mode !== "notes" && hundredths(item.stage_weight) === null) : !validCriteria || !config.weights_saved)) {
      setError("Konfigurasi draft belum valid untuk disimpan."); return false;
    }
    if (scheduleDirty && (!schedule.start_at || !schedule.end_at || schedule.end_at <= schedule.start_at)) {
      setError("Jadwal mulai dan akhir WIB belum valid."); return false;
    }
    setBusy(true); setError("");
    try {
      let current = config;
      if (dirty) {
        if (tab === "weights") {
          current = (await saveAssessmentWeights(token(), editionId, {version: current.version, stages: weights.map((item) => ({...item, stage_weight: item.assessment_mode === "notes" ? "0" : item.stage_weight}))})).data;
        } else {
          current = (await saveAssessmentCriteria(token(), editionId, stage, {version: current.stages.find((item) => item.stage === stage)?.config_version ?? 0, criteria: criteria.map((item) => ({criterion_key: item.criterion_key, criterion_name: item.criterion_name.trim(), criterion_weight: item.criterion_weight}))})).data;
        }
      }
      if (scheduleDirty) {
        current = (await saveAssessmentSchedule(token(), editionId, stage, {version: current.stages.find((item) => item.stage === stage)?.config_version ?? 0, start_at: wibIso(schedule.start_at), end_at: wibIso(schedule.end_at)})).data;
      }
      setConfig(current); setDirty(false); setScheduleDirty(false); setMessage("Perubahan berhasil disimpan.");
      return true;
    } catch (reason) { setError(getReadableApiError(reason)); return false; }
    finally { setBusy(false); }
  }
  async function save() {
    if (!config || editionId === null) return;
    setBusy(true); setError(""); setMessage("");
    try {
      const response = tab === "weights"
        ? await saveAssessmentWeights(token(), editionId, {version: config.version, stages: weights.map((item) => ({...item, stage_weight: item.assessment_mode === "notes" ? "0" : item.stage_weight}))})
        : await saveAssessmentCriteria(token(), editionId, stage, {version: activeStage?.config_version ?? 0, criteria: criteria.map((item) => ({criterion_key: item.criterion_key, criterion_name: item.criterion_name.trim(), criterion_weight: item.criterion_weight}))});
      setConfig(response.data); setDirty(false); setMessage("Konfigurasi berhasil disimpan.");
      setCriteria(criterionDraft(response.data.stages.find((item) => item.stage === stage)?.criteria ?? [], activeStage?.assessment_mode));
    } catch (reason) { setError(getReadableApiError(reason)); }
    finally { setBusy(false); }
  }
  async function saveSchedule() {
    if (!config || editionId === null || !activeStage || !schedule.start_at || !schedule.end_at) return;
    setBusy(true); setError(""); setMessage("");
    try { const response = await saveAssessmentSchedule(token(), editionId, stage, {version: activeStage.config_version, start_at: wibIso(schedule.start_at), end_at: wibIso(schedule.end_at)}); setConfig(response.data); setScheduleDirty(false); setMessage("Jadwal penilaian berhasil disimpan."); }
    catch (reason) { setError(getReadableApiError(reason)); } finally { setBusy(false); }
  }

  return <div className="space-y-6 text-white">
    <div><p className="text-sm text-[var(--gold-1)]">Dashboard / Konfigurasi Penilaian</p><h1 className="assessment-page-title">Konfigurasi Penilaian</h1><p className="text-sm text-gray-400">Atur bobot tahapan dan kriteria untuk setiap edisi.</p></div>
    <GoldCard><label className="assessment-field-label" htmlFor="assessment-edition">Edisi Lomba</label><select id="assessment-edition" className="assessment-control" value={editionId ?? ""} onChange={(event) => { const next = Number(event.target.value); if (next === editionId) return; requestLeave(() => { setConfig(null); setLoading(true); setEditionId(next); setDirty(false); setScheduleDirty(false); }); }}><option value="" disabled>Pilih edisi aktif</option>{editions.map((item) => <option key={item.id} value={item.id}>{item.year} — {item.name}</option>)}</select></GoldCard>
    {loading && <p>Memuat konfigurasi...</p>}{error && <p role="alert" className="text-red-400">{error}</p>}<StatusToast message={message} tone="success" onClose={() => setMessage("")} />
    {!loading && editionId === null && <GoldCard>Belum ada edisi aktif. Aktifkan edisi dari menu Edisi Lomba.</GoldCard>}
    {config?.formula_version === "legacy" && <GoldCard>Histori edisi ini menggunakan formula legacy dan hanya dapat dibaca melalui rekap existing.</GoldCard>}
    {config?.formula_version === "direct_v1" && <>
      <div className="grid gap-4 sm:grid-cols-2"><GoldCard>Total Bobot Tahapan: {(total / 100).toFixed(2)} / 100%</GoldCard><GoldCard>Kriteria Tersimpan: {config.stages.filter((item) => item.criteria_saved).length} / {config.stages.filter((item) => item.assessment_mode === "numeric").length} tahap angka</GoldCard></div>
      <div className="flex gap-2"><GoldButton className="assessment-compact-button" size="sm" variant={tab === "weights" ? "primary" : "outline"} onClick={() => selectTab("weights")}>Bobot Tahapan</GoldButton><GoldButton className="assessment-compact-button" size="sm" variant={tab === "criteria" ? "primary" : "outline"} onClick={() => selectTab("criteria")}>Kriteria & Bobot</GoldButton></div>
      {tab === "weights" ? <GoldCard><h2 className="font-semibold mb-4">Pengaturan Bobot Tahapan</h2><div className="overflow-x-auto"><table className="assessment-table w-full text-sm"><thead><tr><th className="text-left p-2">Tahapan</th><th className="text-left p-2">Jenis Penilaian</th><th className="text-left p-2">Bobot (%)</th><th>Status</th></tr></thead><tbody>{weights.map((item, index) => <tr key={item.stage}><td className="p-2">{labels[item.stage]}</td><td className="p-2">{item.stage === "Pre Camp" ? <select className="assessment-control" value={item.assessment_mode} disabled={!config.can_edit_weights || busy} onChange={(event) => { const mode = event.target.value; if (mode === "notes" && item.assessment_mode !== "notes") setPendingMode({index, mode}); else updateWeight(index, {assessment_mode: mode, stage_weight: mode === "notes" ? "0" : ""}); }}><option value="numeric">Angka</option><option value="notes">Catatan Saja</option></select> : "Angka"}</td><td className="p-2">{item.assessment_mode === "notes" ? "—" : <input aria-label={`Bobot ${labels[item.stage]}`} className="w-24 assessment-control" value={item.stage_weight} disabled={!config.can_edit_weights} onChange={(event) => updateWeight(index, {stage_weight: event.target.value})} placeholder="0–100" />}</td><td>{config.stages[index]?.locked_at ? "Terkunci" : "Draft"}</td></tr>)}</tbody></table></div>{total !== 10000 && <p className="text-red-400 text-sm">Total harus tepat 100%.</p>}<div className="mt-4"><GoldButton className="assessment-compact-button" size="sm" disabled={busy || !dirty || !config.can_edit_weights || total !== 10000 || weights.some((item) => item.assessment_mode !== "notes" && hundredths(item.stage_weight) === null)} onClick={() => void save()}>Simpan Bobot Tahapan</GoldButton></div></GoldCard>
      : <GoldCard>
        <div className="flex flex-wrap items-center justify-between gap-3"><h2 className="font-semibold">Kriteria & Bobot</h2><select className="assessment-control" value={stage} onChange={(event) => selectStage(event.target.value)}>{stages.map((item) => <option key={item} value={item}>{labels[item]}</option>)}</select></div>
        <p className="text-sm text-gray-400 my-3">{criteria.length} baris draft · total {(criteriaTotal / 100).toFixed(2)}%</p>
        {activeStage?.assessment_mode === "notes" ? <p>Tahap ini hanya menerima catatan.</p> : <>
          <p className="text-xs text-gray-400 mb-3">Bobot setiap kriteria menentukan skor maksimal yang dapat diberikan juri.</p>
          <div className="space-y-2">
            <div className="grid grid-cols-[minmax(0,1fr)_6rem_auto] gap-2 text-xs font-semibold text-gray-400"><span>Nama Kriteria</span><span>Bobot (%)</span><span className="w-[5.5rem] text-center">Aksi</span></div>
            {criteria.map((item, index) => <div className="grid grid-cols-[minmax(0,1fr)_6rem_auto] gap-2 items-center" key={item.draft_key}>
              <input aria-label={`Nama kriteria ${index + 1}`} maxLength={255} className="assessment-control w-full min-w-0" value={item.criterion_name} disabled={!activeStage?.can_edit || busy} onChange={(event) => updateCriterion(index, {criterion_name: event.target.value})} />
              <input aria-label={`Bobot kriteria ${index + 1}`} type="number" min="0.01" max="100" step="0.01" inputMode="decimal" className="assessment-control w-24 min-w-0" value={item.criterion_weight} disabled={!activeStage?.can_edit || busy} onChange={(event) => updateCriterion(index, {criterion_weight: event.target.value})} />
              <button type="button" className="inline-flex w-[5.5rem] items-center justify-center gap-1 rounded-xl border border-red-500/20 bg-red-500/10 px-2 py-1.5 text-xs text-red-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 disabled:cursor-not-allowed disabled:opacity-50" disabled={!activeStage?.can_edit || busy} onClick={() => { if (item.criterion_key) setPendingCriterion(item); else removeCriterion(item); }}><Trash2 size={12} /> Hapus</button>
            </div>)}
          </div>
          {dirty && !validCriteria && <p role="alert" className="mt-3 text-sm text-red-400">Isi nama unik dan bobot 0,01–100 dengan maksimal dua desimal; total harus tepat 100%.</p>}
          <div className="flex flex-wrap gap-2 mt-4"><GoldButton className="assessment-compact-button" size="sm" variant="outline" disabled={!activeStage?.can_edit || busy} onClick={() => { setCriteria((current) => [...current, {draft_key: `new-${++nextDraftKey.current}`, criterion_name: "", criterion_weight: ""}]); setDirty(true); }}><Plus size={14} /> Tambah Kriteria</GoldButton><GoldButton className="assessment-compact-button" size="sm" disabled={busy || !dirty || !activeStage?.can_edit || !config.weights_saved || !validCriteria} onClick={() => void save()}>Simpan Konfigurasi Kriteria</GoldButton></div>
        </>}
      </GoldCard>}
      <GoldCard><h2 className="font-semibold mb-1">Periode Pengisian Nilai</h2><p className="mb-3 text-xs text-gray-400">Awal periode membuka akses nilai resmi dan mengunci konfigurasi terkait; akhir periode menutup input nilai tanpa membuka kembali kunci. Jadwal kegiatan publik di Halaman Utama diatur terpisah.</p><label htmlFor="assessment-stage" className="assessment-field-label">Tahap</label><select id="assessment-stage" className="assessment-control mb-3" value={stage} onChange={(event) => selectStage(event.target.value)}>{stages.map((item) => <option key={item} value={item}>{labels[item]}</option>)}</select><p className="text-sm text-gray-400 mb-3">Status: {activeStage?.locked_at ? `Terkunci sejak ${new Date(activeStage.locked_at).toLocaleString("id-ID", {timeZone: "Asia/Jakarta"})} WIB` : activeStage?.ready ? "Siap" : "Draft / belum siap"}</p>
        <div className="grid gap-3 sm:grid-cols-2 mt-5"><label className="assessment-field-label">Mulai (WIB)<input type="datetime-local" value={schedule.start_at} disabled={!activeStage?.can_edit} className="block assessment-control" onChange={(event) => { setSchedule((current) => ({...current, start_at: event.target.value})); setScheduleDirty(true); }} /></label><label className="assessment-field-label">Akhir (WIB)<input type="datetime-local" value={schedule.end_at} disabled={!activeStage?.can_edit} className="block assessment-control" onChange={(event) => { setSchedule((current) => ({...current, end_at: event.target.value})); setScheduleDirty(true); }} /></label></div><div className="mt-3"><GoldButton className="assessment-compact-button" size="sm" disabled={busy || !scheduleDirty || !activeStage?.can_edit || !activeStage?.ready || !schedule.start_at || !schedule.end_at || schedule.end_at <= schedule.start_at} onClick={() => void saveSchedule()}>Simpan Jadwal</GoldButton></div>
      </GoldCard>
    </>}
    {pendingAction && <div ref={unsavedDialogRef} tabIndex={-1} role="dialog" aria-modal="true" aria-labelledby="assessment-unsaved-title" className="fixed inset-0 z-[100] flex items-center justify-center bg-black/70 px-4 backdrop-blur-sm" onKeyDown={(event) => { if (event.key === "Escape" && !busy) setPendingAction(null); if (event.key === "Tab") { const controls = Array.from(unsavedDialogRef.current?.querySelectorAll<HTMLButtonElement>("button:not(:disabled)") ?? []); if (!controls.length) return; if (event.shiftKey && document.activeElement === controls[0]) { event.preventDefault(); controls[controls.length - 1].focus(); } else if (!event.shiftKey && document.activeElement === controls[controls.length - 1]) { event.preventDefault(); controls[0].focus(); } } }}>
      <div className="w-full max-w-md assessment-modal-panel p-5">
        <h2 id="assessment-unsaved-title" className="assessment-modal-title">Perubahan belum disimpan</h2>
        <p className="assessment-modal-copy mt-2">Simpan perubahan sebelum berpindah, buang draft, atau tetap di halaman ini.</p>
        {error && <p role="alert" className="text-sm text-red-400 mt-2">{error}</p>}
        <div className="flex flex-wrap justify-end gap-2 mt-5">
          <GoldButton className="assessment-compact-button" size="sm" variant="outline" disabled={busy} onClick={() => setPendingAction(null)}>Batal</GoldButton>
          <GoldButton className="assessment-compact-button" size="sm" variant="ghost" disabled={busy} onClick={() => { const action = pendingAction; resetDraft(); setPendingAction(null); action(); }}>Buang Perubahan</GoldButton>
          <GoldButton className="assessment-compact-button" size="sm" disabled={busy || (dirty && (tab === "weights" ? total !== 10000 : !validCriteria)) || (scheduleDirty && (!schedule.start_at || !schedule.end_at || schedule.end_at <= schedule.start_at))} onClick={() => void saveAllPending().then((saved) => { if (saved) { const action = pendingAction; setPendingAction(null); action(); } })}>{busy ? "Menyimpan..." : "Simpan"}</GoldButton>
        </div>
      </div>
    </div>}
    <ActionModal open={pendingCriterion !== null} title="Hapus Kriteria" message={`Hapus kriteria "${pendingCriterion?.criterion_name ?? ""}" dari draft? Perubahan baru diterapkan setelah konfigurasi disimpan.`} confirmLabel="Hapus dari Draft" danger busy={busy} onClose={() => setPendingCriterion(null)} onConfirm={() => { if (pendingCriterion) removeCriterion(pendingCriterion); }} />
    <ActionModal open={pendingMode !== null} title="Ubah Jenis Penilaian" message="Kontribusi nilai Pra Karantina akan menjadi 0%. Sesuaikan bobot tahapan lain agar total kembali 100%. Kriteria yang sudah tersimpan tidak dihapus." confirmLabel="Ubah ke Catatan Saja" busy={busy} onClose={() => setPendingMode(null)} onConfirm={() => { if (pendingMode) updateWeight(pendingMode.index, {assessment_mode: pendingMode.mode, stage_weight: "0"}); setPendingMode(null); }} />
  </div>;
}
