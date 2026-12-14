"use client";

import { useCallback, useEffect, useState } from "react";
import GoldCard from "../../../../components/dashboard/GoldCard";
import { GoldButton } from "../../../../components/ui/GoldButton";
import ActionModal from "../../../../components/ui/ActionModal";
import StatusToast from "../../../../components/ui/StatusToast";
import { apiRequest, getReadableApiError } from "../../../../lib/api";
import { getParticipantAuthSession } from "../../../../lib/auth-storage";
import type { AssessmentConfiguration } from "../../../../lib/assessment-config-api";

type RecapRow = {
  participant_id: string; participant_name: string; participant_number: string | null;
  gender: string | null; selection_status: string; stages: Record<string, {
    mode: string | null; required: number; submitted: number; complete: boolean;
    missing_judge_ids: number[]; average: string | null;
  }>;
  final_complete: boolean; final_score_base: string | null;
  admin_score_adjustment: string; final_score: string | null;
};
type ScoreRow = { id: number; participant_id: string; judge_user_id: number; stage: string; score_type: string; score: Record<string, string | number>; total_score: number; revision_version?: number };
type Top20 = { ready: boolean; missing: RecapRow[]; ties_at_quota: Record<string, string>; top_encik: RecapRow[]; top_puan: RecapRow[] };
const token = () => getParticipantAuthSession()?.token ?? "";
const scoreValid = (value: string, maximum: string) => /^(?:0|[1-9]\d*)(?:\.\d{1,2})?$/.test(value) && Number(value) <= Number(maximum);

export default function DirectAdminScoring({ editionId, config, readOnly = false }: { editionId: number; config: AssessmentConfiguration; readOnly?: boolean }) {
  const [stage, setStage] = useState(config.stages[0]?.stage ?? "Audition");
  const [participantId, setParticipantId] = useState("");
  const [judgeId, setJudgeId] = useState(0);
  const [rows, setRows] = useState<RecapRow[]>([]);
  const [scores, setScores] = useState<ScoreRow[]>([]);
  const [values, setValues] = useState<Record<string, string>>({});
  const [reason, setReason] = useState("");
  const [note, setNote] = useState("");
  const [top20, setTop20] = useState<Top20 | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [dirty, setDirty] = useState(false);
  const [confirmation, setConfirmation] = useState<{ title: string; message: string; action: () => void } | null>(null);
  const stageConfig = config.stages.find((item) => item.stage === stage);
  const participant = rows.find((item) => item.participant_id === participantId);
  const existing = scores.find((item) => item.participant_id === participantId && item.judge_user_id === judgeId && item.stage === stage && item.score_type === "official");
  const official = stageConfig?.assignments.filter((item) => item.permission === "official") ?? [];
  const valid = Boolean(stageConfig?.criteria.length && stageConfig.criteria.every((item) => scoreValid(values[item.criterion_key] ?? "", item.criterion_weight)));
  const previewTotal = stageConfig?.criteria.reduce((sum, item) => sum + Number(values[item.criterion_key] || 0), 0).toFixed(2) ?? "0.00";

  const refresh = useCallback(async () => {
    const [recap, scoreResult] = await Promise.all([
      apiRequest<{data: RecapRow[]}>(`/judge/scores/recap?edition_id=${editionId}`, {token: token()}),
      apiRequest<{data: ScoreRow[]}>(`/judge/scores?edition_id=${editionId}`, {token: token()}),
    ]);
    setRows(recap.data); setScores(scoreResult.data);
  }, [editionId]);
  useEffect(() => { void Promise.resolve().then(refresh).catch((cause) => setError(getReadableApiError(cause))); }, [refresh]);
  useEffect(() => {
    if (stage !== "Audition" || readOnly) return;
    let live = true;
    apiRequest<{data: Top20}>("/super-admin/scoring/audition/top20-preview", {token: token()})
      .then(({data}) => { if (live) setTop20(data); })
      .catch((cause) => { if (live) setError(getReadableApiError(cause)); });
    return () => { live = false; };
  }, [stage, scores, readOnly]);
  function choose(nextStage: typeof stage, nextParticipant: string, nextJudge: number) {
    if (busy) return;
    if (dirty) { setConfirmation({title: "Buang Perubahan", message: "Buang nilai atau catatan yang belum disimpan?", action: () => chooseDirect(nextStage, nextParticipant, nextJudge)}); return; }
    chooseDirect(nextStage, nextParticipant, nextJudge);
  }
  function chooseDirect(nextStage: typeof stage, nextParticipant: string, nextJudge: number) {
    const record = scores.find((item) => item.participant_id === nextParticipant && item.judge_user_id === nextJudge && item.stage === nextStage && item.score_type === "official");
    setStage(nextStage); setParticipantId(nextParticipant); setJudgeId(nextJudge);
    setValues(record ? Object.fromEntries(Object.entries(record.score).map(([key, value]) => [key, String(value)])) : {});
    setReason(""); setNote(""); setError(""); setDirty(false);
  }

  async function save() {
    if (busy) return;
    if (!participant || !stageConfig || !judgeId || !valid) return;
    if (existing && reason.trim().length < 5) { setError("Alasan koreksi minimal 5 karakter."); return; }
    setConfirmation({title: existing ? "Konfirmasi Koreksi Nilai" : "Konfirmasi Submit Nilai", message: existing ? `Koreksi nilai lama ${existing.total_score.toFixed(2)} menjadi ${previewTotal}?` : `Submit nilai ${previewTotal} atas nama juri terpilih?`, action: () => { void saveConfirmed(); }});
  }
  async function saveConfirmed() {
    if (busy || !participant || !stageConfig || !judgeId || !valid) return;
    setBusy(true); setError(""); setNotice("");
    try {
      if (existing) {
        await apiRequest(`/super-admin/scoring/scores/${existing.id}/correct`, {method: "PATCH", token: token(), body: {edition_id: editionId, score: values, reason: reason.trim(), revision_version: existing.revision_version ?? 0}});
        setNotice("Koreksi tersimpan dengan riwayat revisi.");
      } else {
        await apiRequest("/judge/scores", {method: "POST", token: token(), body: {edition_id: editionId, participant_id: participantId, stage, score_type: "official", judge_user_id: judgeId, config_version: stageConfig.config_version, score: values}});
        setNotice("Nilai resmi tersimpan.");
      }
      await refresh(); setReason(""); setDirty(false);
    } catch (cause) { setError(getReadableApiError(cause)); }
    finally { setBusy(false); }
  }
  async function saveNote() {
    if (!participant || !stageConfig || !note.trim()) return;
    setBusy(true); setError(""); setNotice("");
    try {
      await apiRequest("/judge/notes", {method: "POST", token: token(), body: {edition_id: editionId, participant_id: participantId, stage, config_version: stageConfig.config_version, content: note.trim()}});
      setNote(""); setDirty(false); setNotice("Catatan penilaian berhasil disimpan.");
    } catch (cause) { setError(getReadableApiError(cause)); }
    finally { setBusy(false); }
  }
  async function applyTop20() {
    if (busy || !top20?.ready) return;
    setConfirmation({title: "Terapkan Top 20 Audisi", message: "Terapkan Top 20 Audisi berdasarkan rekap backend? Status peserta akan diperbarui.", action: () => { void applyTop20Confirmed(); }});
  }
  async function applyTop20Confirmed() {
    if (busy) return;
    setBusy(true); setError("");
    try {
      await apiRequest("/super-admin/scoring/audition/top20-apply", {method: "POST", token: token()});
      setNotice("Top 20 diterapkan."); await refresh();
    } catch (cause) { setError(getReadableApiError(cause)); }
    finally { setBusy(false); }
  }
  return <div className="space-y-5 text-white">
    <h1 className="assessment-page-title">Tahapan & Nilai</h1>
    <div className="flex flex-wrap gap-2">{config.stages.map((item) => <GoldButton className="assessment-compact-button" key={item.stage} variant={stage === item.stage ? "primary" : "outline"} onClick={() => choose(item.stage, "", 0)}>{item.stage}</GoldButton>)}</div>
    <GoldCard><h2 className="font-semibold text-[var(--gold-1)]">Rekap Penilaian {stage}</h2><p className="text-sm text-gray-400">Nilai tahap dan akhir berasal dari rekap backend. Tanda — berarti belum lengkap.</p>
      <div className="mt-3 overflow-x-auto"><table className="assessment-table w-full text-sm"><thead><tr className="border-b border-zinc-700 text-left"><th className="p-2">Peserta</th><th className="p-2">Kategori</th><th className="p-2">Penilai resmi</th><th className="p-2">Nilai tahap</th><th className="p-2">Dasar</th><th className="p-2">Penyesuaian</th><th className="p-2">Nilai akhir</th></tr></thead><tbody>{rows.map((item) => <tr key={item.participant_id} className="border-b border-zinc-800"><td className="p-2">{item.participant_name}</td><td className="p-2">{item.gender ?? "—"}</td><td className="p-2">{item.stages[stage]?.submitted ?? 0}/{item.stages[stage]?.required ?? 0}</td><td className="p-2">{item.stages[stage]?.complete ? item.stages[stage].average : "—"}</td><td className="p-2">{item.final_complete ? item.final_score_base : "—"}</td><td className="p-2">{item.admin_score_adjustment}</td><td className="p-2">{item.final_complete ? item.final_score : "—"}</td></tr>)}</tbody></table></div>
    </GoldCard>
    {!readOnly && stage === "Audition" && <GoldCard><h2 className="font-semibold text-[var(--gold-1)]">Auto Top 20 Audisi</h2>{top20 ? <><p className="text-sm">Encik {top20.top_encik.length}/10 · Puan {top20.top_puan.length}/10 · Belum lengkap {top20.missing.length}</p>{top20.missing.length > 0 && <ul className="mt-2 text-sm text-[var(--gold-1)]">{top20.missing.map((row) => <li key={row.participant_id}>{row.participant_name}: {row.stages.Audition?.missing_judge_ids.map((id) => official.find((judge) => judge.judge_user_id === id)?.judge_name ?? `Juri #${id}`).join(", ") || "kategori/penilaian belum lengkap"}</li>)}</ul>}{Object.keys(top20.ties_at_quota).length > 0 && <p className="text-[var(--gold-1)]">Seri pada batas kuota; keputusan manual diperlukan.</p>}<div className="mt-3"><GoldButton className="assessment-compact-button" disabled={!top20.ready || busy} onClick={() => void applyTop20()}>Terapkan Top 20</GoldButton></div></> : <p>Memuat preview...</p>}</GoldCard>}
    {!readOnly && <GoldCard><h2 className="font-semibold text-[var(--gold-1)] mb-3">Input dan Koreksi Nilai Admin</h2><p className="text-sm text-gray-400 mb-3">Admin memilih juri resmi; koreksi memerlukan alasan dan menyimpan revisi.</p>
      <div className="flex flex-wrap gap-3"><label className="assessment-field-label">Peserta<select className="block assessment-control" value={participantId} onChange={(event) => choose(stage, event.target.value, judgeId)}><option value="">Pilih peserta</option>{rows.filter((item) => stageConfig?.eligible_participant_ids.includes(item.participant_id)).map((item) => <option key={item.participant_id} value={item.participant_id}>{item.participant_name}</option>)}</select></label><label className="assessment-field-label">Juri resmi<select className="block assessment-control" value={judgeId} onChange={(event) => choose(stage, participantId, Number(event.target.value))}><option value={0}>Pilih juri</option>{official.map((item) => <option key={item.judge_user_id} value={item.judge_user_id}>{item.judge_name}</option>)}</select></label></div>
      {stageConfig?.assessment_mode === "notes" && <p className="mt-3">Tahap ini hanya catatan; tidak menerima skor angka.</p>}
      {stageConfig?.assessment_mode === "numeric" && participant && judgeId > 0 && <><div className="grid gap-3 sm:grid-cols-2 mt-4">{stageConfig.criteria.map((item) => <label className="assessment-field-label" key={item.criterion_key}>{item.criterion_name} ({item.criterion_weight}%)<input type="number" min="0" max={item.criterion_weight} step="0.01" placeholder={`0–${item.criterion_weight}`} value={values[item.criterion_key] ?? ""} onChange={(event) => { setValues((current) => ({...current, [item.criterion_key]: event.target.value})); setDirty(true); }} className="block w-full assessment-control" /><small className="text-gray-400">Rentang skor: 0–{item.criterion_weight} poin</small></label>)}</div><p className="my-3">Total sementara: {valid ? previewTotal : "Belum lengkap"} {existing && `· Nilai lama ${existing.total_score.toFixed(2)} · Revisi ${existing.revision_version ?? 0}`}</p>{existing && <label className="assessment-field-label mb-3">Alasan koreksi<textarea value={reason} onChange={(event) => { setReason(event.target.value); setDirty(true); }} minLength={5} maxLength={3000} className="block w-full assessment-control" /></label>}<GoldButton className="assessment-compact-button" disabled={!valid || busy || (!existing && !stageConfig.can_submit) || Boolean(existing && reason.trim().length < 5)} onClick={() => void save()}>{busy ? "Menyimpan..." : existing ? "Simpan Koreksi" : "Konfirmasi Submit Nilai"}</GoldButton></>}
      {participant && <div className="mt-5"><label className="assessment-field-label">Catatan<textarea value={note} maxLength={5000} onChange={(event) => { setNote(event.target.value); setDirty(true); }} disabled={!stageConfig?.can_write_note || busy} className="block w-full assessment-control mt-1" /></label><div className="mt-3"><GoldButton className="assessment-compact-button" disabled={!stageConfig?.can_write_note || !note.trim() || busy} onClick={() => void saveNote()}>Simpan Catatan</GoldButton></div></div>}
    </GoldCard>}<StatusToast message={notice} tone="success" onClose={() => setNotice("")} />{error && <p role="alert" className="text-red-400">{error}</p>}
    <ActionModal open={confirmation !== null} title={confirmation?.title ?? "Konfirmasi"} message={confirmation?.message ?? ""} confirmLabel="Lanjutkan" danger={confirmation?.title === "Buang Perubahan"} busy={busy} onClose={() => setConfirmation(null)} onConfirm={() => { const action = confirmation?.action; setConfirmation(null); action?.(); }} />
  </div>;
}
