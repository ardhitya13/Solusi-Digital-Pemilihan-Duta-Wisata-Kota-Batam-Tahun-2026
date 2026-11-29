// =============================================
// TYPES & INTERFACES (ENGLISH KEYS)
// =============================================

/**
 * Tipe gender peserta yang dipakai lintas modul data.
 */
export type Gender = "Encik" | "Puan";

export type StageStatus =
  | "Pending"
  | "Verified"
  | "TechnicalMeeting"
  | "Rejected"
  | "Audition"
  | "Top20"
  | "PreCamp"
  | "Camp"
  | "GrandFinal"
  | "Winner";

export type ScheduleStatus = "active" | "upcoming" | "done";

export type CriteriaKey = string;

export type JudgeType = "judge" | "main" | "mentor" | "committee" | "camp_team";
export type VerificationStatus = "Pending" | "NeedsRevision" | "Verified" | "Rejected";
export type SelectionStageKey =
  | "Verification"
  | "Technical Meeting"
  | "Audition"
  | "Pre Camp"
  | "Camp"
  | "Grand Final"
  | "Final Result";
export type ScoreStageKey = "Audition" | "Camp" | "Grand Final";
export type JudgeAssignedStageKey = "Audition" | "Pre Camp" | "Camp" | "Grand Final";
export type ParticipantProgressStageKey = "Technical Meeting" | "Audition" | "Pre Camp" | "Camp" | "Grand Final";
export type AdminScoreStage = "Technical Meeting" | ScoreStageKey | "Pre Camp" | "Final Result";
export type ScoreType = "official" | "mentor_observation";
export type ScoreVisibility = "panel" | "private" | "main_judges";
export type ParticipantStageProgress = Record<ParticipantProgressStageKey, boolean>;
export type ParticipantNoteStageKey = Exclude<AdminScoreStage, "Final Result">;
export type ParticipantNoteAuthorRole = "admin" | "judge" | "committee";

export interface CriteriaItem {
  key: CriteriaKey;
  label: string; // UI label boleh Indonesia
  weight: number;
}

export interface WinnerCategory {
  title: string;
  description: string;
}

export type NewsBlock =
  | { type: "paragraph"; text: string }
  | { type: "heading"; text: string }
  | { type: "quote"; text: string; author?: string }
  | { type: "list"; items: string[] }
  | { type: "image"; src: string; alt?: string; caption?: string };

export interface NewsItem {
  id: string;
  title: string;
  image: string;     // cover
  date: string;      // yyyy-mm-dd
  category: string;
  contentHtml?: string; // rich content from TinyMCE

  // short preview for card list
  excerpt: string;

  // LONG article content
  body: NewsBlock[];
}

export type Score = Record<string, number>;

export interface ParticipantScore {
  judgeId: string;
  judgeName: string;
  stage: string;
  score: Score;
  submittedAt: string; // ISO datetime
}

export type ParticipantVerificationIssueTarget =
  | "identityCard"
  | "closeUpPhoto"
  | "fullBodyPhoto"
  | "formS01"
  | "formS02"
  | "formS03"
  | "formS04"
  | "instagram"
  | "phone"
  | "education";

export interface ParticipantVerificationIssue {
  id: string;
  target: ParticipantVerificationIssueTarget;
  status: "revision_required";
  message: string;
}

export interface ParticipantReviewItem {
  id: string;
  scope: "biodata" | "document";
  target: string;
  label: string;
  status: "ok" | "revision_required";
  note: string;
}

export interface ParticipantDocumentItem {
  key: string;
  label: string;
  status: "missing" | "submitted" | "revision_required" | "verified";
  note?: string;
  url?: string;
  mimeType?: string;
  originalName?: string;
}

export interface Participant {
  id: string;
  number: string; // ex: ECK-001
  auditionNumber?: string;
  participantCode?: string;
  name: string;
  nickname?: string;
  fullName?: string;
  religion?: string;
  gender: Gender;

  nationalId: string; // NIK
  currentStatus?: string;
  birthPlace: string;
  birthDate: string; // yyyy-mm-dd
  domicileAddress?: string;
  ktpAddress?: string;
  heightCm: number;
  weightKg?: string;
  shirtSize?: string;
  chestCircumferenceCm?: string;
  waistCircumferenceCm?: string;
  hipCircumferenceCm?: string;
  pantsSize?: string;
  shoeSize?: string;

  education: string;
  instagram: string;
  tiktok?: string;
  parentPhone?: string;
  fatherName?: string;
  motherName?: string;
  phone: string;
  email: string;
  occupation?: string;
  skills?: string;
  hobbies?: string;
  languages?: string;
  vision?: string;
  mission?: string;
  experience?: string;
  achievement?: string;

  photo: string;
  status: StageStatus;
  verificationStatus?: VerificationStatus;
  selectionStage?: SelectionStageKey;
  stageProgress?: ParticipantStageProgress;
  adminVerificationNote?: string;
  adminRevisionNote?: string;
  reviewItems?: ParticipantReviewItem[];
  documents?: ParticipantDocumentItem[];
  submittedToAdmin?: boolean;
  eliminatedInAudition?: boolean;
  rejectionReason?: string;
  verificationIssues?: ParticipantVerificationIssue[];
  agreementNoAgency?: "yes" | "no";
  agencyName?: string;
  agreementParentPermission?: "yes" | "no";
  agreementAllStages?: "yes" | "no";
  motivationStatement?: string;
  contributionIdea?: string;
  publicSpeakingExperience?: string;
  registeredAt: string; // yyyy-mm-dd
  scores: ParticipantScore[];
  likes?: number;
}

export interface Judge {
  id: string;
  name: string;
  email?: string;
  title: string;
  organization: string;
  stages: string[];
  assignedStages?: JudgeAssignedStageKey[];
  avatar: string;
  judgeType?: JudgeType;
}

export interface ScheduleItem {
  activity: string;
  date: string;
  status: ScheduleStatus;
}

export interface ScoreRecord {
  id: string;
  participantId: string;
  participantName: string;
  judgeId: string;
  judgeName: string;
  stage: string;
  stageKey?: ScoreStageKey;
  judgeRole?: JudgeType;
  scoreType?: ScoreType;
  visibility?: ScoreVisibility;
  score: Score;
  totalScore: number;
  note?: string;
  submittedAt: string;
}

export interface ParticipantStageNote {
  id: string;
  participantId: string;
  participantName: string;
  stage: ParticipantNoteStageKey;
  authorName: string;
  authorRole: ParticipantNoteAuthorRole;
  content: string;
  createdAt: string;
}

type MockParticipantSeed = Participant;
type MockJudgeSeed = Omit<Judge, "assignedStages"> & {
  stages: JudgeAssignedStageKey[];
  judgeType: JudgeType;
};

// =============================================
// CONSTANTS
// =============================================

const malePhoto =
  "https://images.unsplash.com/photo-1648448942225-7aa06c7e8f79?w=400&q=80";
const femalePhoto =
  "https://images.unsplash.com/photo-1642629428997-422b3181aedd?w=400&q=80";

/**
 * Daftar stage yang dapat di-assign ke akun juri.
 */
export const stages: JudgeAssignedStageKey[] = [
  "Audition",
  "Pre Camp",
  "Camp",
  "Grand Final",
];
/**
 * Urutan stage progres peserta untuk pelacakan kelulusan bertahap.
 */
export const participantProgressStages: ParticipantProgressStageKey[] = [
  "Technical Meeting",
  "Audition",
  "Pre Camp",
  "Camp",
  "Grand Final",
];
/**
 * Tahapan seleksi utama dari verifikasi hingga final result.
 */
export const selectionStages: SelectionStageKey[] = [
  "Verification",
  "Technical Meeting",
  "Audition",
  "Pre Camp",
  "Camp",
  "Grand Final",
  "Final Result",
];
export const verificationStatusLabels: Record<VerificationStatus, string> = {
  Pending: "Pending",
  NeedsRevision: "Perlu Perbaikan",
  Verified: "Terverifikasi",
  Rejected: "Ditolak",
};
export const selectionStageLabels: Record<SelectionStageKey, string> = {
  Verification: "Verifikasi",
  "Technical Meeting": "Technical Meeting",
  Audition: "Audisi",
  "Pre Camp": "Pra Karantina",
  Camp: "Karantina",
  "Grand Final": "Grand Final",
  "Final Result": "Nilai Akhir",
};

/**
 * Membentuk map progres stage peserta berdasarkan selection stage saat ini.
 */
export function buildParticipantStageProgress(selectionStage: SelectionStageKey): ParticipantStageProgress {
  return {
    "Technical Meeting":
      selectionStage === "Technical Meeting" ||
      selectionStage === "Audition" ||
      selectionStage === "Pre Camp" ||
      selectionStage === "Camp" ||
      selectionStage === "Grand Final" ||
      selectionStage === "Final Result",
    Audition:
      selectionStage === "Audition" ||
      selectionStage === "Pre Camp" ||
      selectionStage === "Camp" ||
      selectionStage === "Grand Final" ||
      selectionStage === "Final Result",
    "Pre Camp":
      selectionStage === "Pre Camp" ||
      selectionStage === "Camp" ||
      selectionStage === "Grand Final" ||
      selectionStage === "Final Result",
    Camp:
      selectionStage === "Camp" ||
      selectionStage === "Grand Final" ||
      selectionStage === "Final Result",
    "Grand Final":
      selectionStage === "Grand Final" ||
      selectionStage === "Final Result",
  };
}

export function getParticipantStageProgress(participant: Participant): ParticipantStageProgress {
  const fallbackProgress = buildParticipantStageProgress(getParticipantSelectionStage(participant));
  return participant.stageProgress
    ? {
        ...fallbackProgress,
        ...participant.stageProgress,
      }
    : fallbackProgress;
}

export function getSelectionStageFromStageProgress(
  progress: ParticipantStageProgress,
  verificationStatus: VerificationStatus
): SelectionStageKey {
  if (verificationStatus !== "Verified") return "Verification";
  if (!progress["Technical Meeting"]) return "Technical Meeting";
  if (!progress.Audition) return "Audition";
  if (!progress["Pre Camp"]) return "Pre Camp";
  if (!progress.Camp) return "Camp";
  if (!progress["Grand Final"]) return "Grand Final";
  return "Grand Final";
}

export const stageCriteriaMap: Record<string, CriteriaItem[]> = {
  Audition: [
    { key: "auditionAppearanceEthicsConfidence", label: "Penampilan, etika dan kepercayaan diri", weight: 25 },
    { key: "auditionCultureTourismKnowledge", label: "Pengetahuan kebudayaan dan pariwisata", weight: 25 },
    { key: "auditionCommunicationForeignLanguage", label: "Kemampuan komunikasi dan bahasa asing", weight: 25 },
    { key: "auditionTalent", label: "Bakat", weight: 25 },
  ],
  "Pre Camp": [
    { key: "preCampAdministrationCompleteness", label: "Kelengkapan Administrasi", weight: 10 },
    { key: "preCampEssayMotivation", label: "Esai/Motivasi Mengikuti Pemilihan", weight: 15 },
    { key: "preCampBatamKnowledge", label: "Pengetahuan Dasar Batam & Kepri", weight: 20 },
    { key: "preCampCommunicationPublicSpeaking", label: "Komunikasi & Public Speaking Awal", weight: 20 },
    { key: "preCampEthicsPersonalityAppearance", label: "Etika, Kepribadian & Penampilan", weight: 15 },
    { key: "preCampDigitalLiteracy", label: "Literasi Digital & Media Sosial", weight: 10 },
    { key: "preCampCommitmentDiscipline", label: "Komitmen & Kedisiplinan Awal", weight: 10 },
  ],
  Camp: [
    { key: "campDisciplinePunctuality", label: "Kedisiplinan & Kehadiran", weight: 10 },
    { key: "campAttitudeEthics", label: "Sikap, Etika & Kerja Sama", weight: 15 },
    { key: "campTourismCultureKnowledge", label: "Pengetahuan Pariwisata & Budaya", weight: 20 },
    { key: "campPublicSpeakingStorytelling", label: "Public Speaking & Storytelling", weight: 20 },
    { key: "campForeignLanguage", label: "Kemampuan Bahasa Asing", weight: 10 },
    { key: "campTalentCreativity", label: "Bakat/Unjuk Kreativitas", weight: 10 },
    { key: "campPersonalBrandingContent", label: "Personal Branding & Konten Digital", weight: 10 },
    { key: "campProblemSolving", label: "Problem Solving & Critical Thinking", weight: 5 },
  ],
  "Grand Final": [
    { key: "grandFinalAppearanceConfidence", label: "Penampilan & Kepercayaan Diri", weight: 30 },
    { key: "grandFinalCultureTourismKnowledge", label: "Pengetahuan Umum, Kebudayaan, dan Pariwisata Kota Batam", weight: 40 },
    { key: "grandFinalPublicSpeaking", label: "Public Speaking", weight: 30 },
  ],
};

export const criteriaList: CriteriaItem[] = stageCriteriaMap["Grand Final"];

export function normalizeStageName(stageName: string) {
  return stageName.toLowerCase().replace(/[\s-]/g, "");
}

/**
 * Mengambil daftar kriteria penilaian berdasarkan nama stage.
 */
export function getStageCriteria(stageName: string): CriteriaItem[] {
  const normalizedTarget = normalizeStageName(stageName);
  const matchedKey = Object.keys(stageCriteriaMap).find(
    (key) => normalizeStageName(key) == normalizedTarget
  );

  return matchedKey ? stageCriteriaMap[matchedKey] : stageCriteriaMap["Grand Final"];
}

/**
 * Menghitung total skor berbobot untuk stage tertentu.
 */
export function calculateStageTotal(score: Score, stageName: string): number {
  const activeCriteria = getStageCriteria(stageName);
  const total = activeCriteria.reduce((sum, criteria) => {
    const value = score[criteria.key] ?? 0;
    return sum + (value * criteria.weight) / 100;
  }, 0);

  return Math.round(total * 100) / 100;
}

export function getParticipantVerificationStatus(participant: Participant): VerificationStatus {
  return participant.verificationStatus ?? legacyStageToVerificationStatus(participant.status);
}

export function getParticipantSelectionStage(participant: Participant): SelectionStageKey {
  return participant.selectionStage ?? legacyStageToSelectionStage(participant.status);
}

export function isParticipantEligibleForScoreStage(participant: Participant, stageName: ScoreStageKey): boolean {
  const selectionStage = getParticipantSelectionStage(participant);

  if (stageName === "Audition") {
    return (
      selectionStage === "Technical Meeting" ||
      selectionStage === "Audition" ||
      selectionStage === "Pre Camp" ||
      selectionStage === "Camp" ||
      selectionStage === "Grand Final" ||
      selectionStage === "Final Result"
    );
  }

  if (stageName === "Camp") {
    return selectionStage === "Camp" || selectionStage === "Grand Final" || selectionStage === "Final Result";
  }

  return selectionStage === "Grand Final" || selectionStage === "Final Result";
}

export function getStageScoreRecords(
  scoreList: ScoreRecord[],
  participantId: string,
  stageName: ScoreStageKey,
  options?: { judgeRole?: JudgeType; scoreType?: ScoreType }
) {
  return scoreList.filter((record) => {
    const sameParticipant = record.participantId === participantId;
    const sameStage = (record.stageKey ?? record.stage) === stageName;
    const sameRole = !options?.judgeRole || (record.judgeRole ?? "main") === options.judgeRole;
    const sameType = !options?.scoreType || (record.scoreType ?? "official") === options.scoreType;
    return sameParticipant && sameStage && sameRole && sameType;
  });
}

export function getAverageStageScore(
  scoreList: ScoreRecord[],
  participantId: string,
  stageName: ScoreStageKey,
  options?: { judgeRole?: JudgeType; scoreType?: ScoreType }
) {
  const records = getStageScoreRecords(scoreList, participantId, stageName, options);
  if (records.length === 0) return 0;
  const total = records.reduce((sum, record) => sum + record.totalScore, 0) / records.length;
  return Math.round(total * 100) / 100;
}

export function calculateFinalWeightedScore(campScore: number, grandFinalScore: number) {
  return Math.round(((campScore * 0.3) + (grandFinalScore * 0.7)) * 100) / 100;
}

export const adminScoreStageLabels: Record<AdminScoreStage, string> = {
  "Technical Meeting": "Technical Meeting",
  Audition: "Audisi",
  "Pre Camp": "Pra Karantina",
  Camp: "Karantina",
  "Grand Final": "Grand Final",
  "Final Result": "Nilai Akhir",
};

export const participantNoteStageOrder: ParticipantNoteStageKey[] = [
  "Technical Meeting",
  "Audition",
  "Pre Camp",
  "Camp",
  "Grand Final",
];

export function getAvailableNoteStages(activeStage: AdminScoreStage): ParticipantNoteStageKey[] {
  if (activeStage === "Final Result") {
    return participantNoteStageOrder;
  }

  const activeIndex = participantNoteStageOrder.indexOf(activeStage as ParticipantNoteStageKey);
  if (activeIndex === -1) {
    return participantNoteStageOrder;
  }

  return participantNoteStageOrder.slice(0, activeIndex + 1);
}

export function getAdminScoreStageLabel(stage: AdminScoreStage) {
  return adminScoreStageLabels[stage];
}

export function sortScoreStages(stageList: ScoreStageKey[]) {
  return [...stageList].sort((a, b) => stages.indexOf(a) - stages.indexOf(b));
}

export function sortJudgeAssignedStages(stageList: JudgeAssignedStageKey[]) {
  return [...stageList].sort((a, b) => stages.indexOf(a) - stages.indexOf(b));
}

export function getJudgeAssignedStages(
  judge?: Pick<Judge, "assignedStages" | "stages"> | null,
) {
  const source =
    judge?.assignedStages ??
    (judge?.stages as JudgeAssignedStageKey[] | undefined) ??
    [];
  const filtered = source.filter(
    (stage): stage is JudgeAssignedStageKey =>
      stage === "Audition" ||
      stage === "Pre Camp" ||
      stage === "Camp" ||
      stage === "Grand Final",
  );

  return sortJudgeAssignedStages(Array.from(new Set(filtered)));
}

export function normalizeJudgeAssignment(
  assignedStages: JudgeAssignedStageKey[],
  judgeType: JudgeType,
) {
  const normalizedStages = sortJudgeAssignedStages(
    Array.from(new Set(assignedStages)),
  );
  const normalizedJudgeType: JudgeType =
    judgeType === "mentor" ||
    judgeType === "committee" ||
    judgeType === "camp_team" ||
    judgeType === "judge"
      ? judgeType
      : "judge";

  return {
    assignedStages: normalizedStages,
    judgeType: normalizedJudgeType,
  } as { assignedStages: JudgeAssignedStageKey[]; judgeType: JudgeType };
}

export function getStageCriteriaAverages(
  scoreList: ScoreRecord[],
  participantId: string,
  stageName: ScoreStageKey,
  options?: { judgeRole?: JudgeType; scoreType?: ScoreType }
) {
  const criteria = getStageCriteria(stageName);
  const stageRecords = getStageScoreRecords(scoreList, participantId, stageName, options);

  return criteria.map((criterion) => {
    if (stageRecords.length === 0) return 0;
    const average =
      stageRecords.reduce((sum, record) => sum + (record.score[criterion.key] ?? 0), 0) / stageRecords.length;
    return Math.round(average * 100) / 100;
  });
}

export function getParticipantAdminStageScore(
  scoreList: ScoreRecord[],
  participantId: string,
  stage: AdminScoreStage
) {
  if (stage === "Final Result") {
    const campScore = getAverageStageScore(scoreList, participantId, "Camp", {
      judgeRole: "judge",
      scoreType: "official",
    });
    const grandFinalScore = getAverageStageScore(scoreList, participantId, "Grand Final", {
      judgeRole: "judge",
      scoreType: "official",
    });

    return calculateFinalWeightedScore(campScore, grandFinalScore);
  }

  if (stage === "Technical Meeting" || stage === "Pre Camp") {
    return 0;
  }

  return getAverageStageScore(scoreList, participantId, stage, {
    judgeRole: "judge",
    scoreType: "official",
  });
}

function legacyStageToVerificationStatus(status: StageStatus): VerificationStatus {
  if (status === "Rejected") return "Rejected";
  if (status === "Verified" || status === "TechnicalMeeting" || status === "Audition" || status === "Top20" || status === "PreCamp" || status === "Camp" || status === "GrandFinal" || status === "Winner") {
    return "Verified";
  }
  return "Pending";
}

function legacyStageToSelectionStage(status: StageStatus): SelectionStageKey {
  if (status === "GrandFinal") return "Grand Final";
  if (status === "Winner") return "Final Result";
  if (status === "Camp") return "Camp";
  if (status === "PreCamp" || status === "Top20") return "Pre Camp";
  if (status === "Audition" || status === "Verified") return "Audition";
  return "Verification";
}

function buildParticipantReviewItems(issues?: ParticipantVerificationIssue[]): ParticipantReviewItem[] {
  if (!issues?.length) return [];

  return issues.map((issue) => ({
    id: issue.id,
    scope: issue.target === "instagram" || issue.target === "phone" || issue.target === "education" ? "biodata" : "document",
    target: issue.target,
    label: reviewTargetLabels[issue.target] ?? issue.target,
    status: "revision_required",
    note: issue.message,
  }));
}

function buildParticipantDocuments(issues?: ParticipantVerificationIssue[]): ParticipantDocumentItem[] {
  const issueMap = new Map((issues ?? []).map((issue) => [issue.target, issue.message]));
  return documentBlueprint.map((item) => ({
    key: item.key,
    label: item.label,
    status: issueMap.has(item.target) ? "revision_required" : "submitted",
    note: issueMap.get(item.target),
  }));
}

const reviewTargetLabels: Record<ParticipantVerificationIssueTarget, string> = {
  identityCard: "KTP",
  closeUpPhoto: "Foto Close Up",
  fullBodyPhoto: "Foto Full Body",
  formS01: "Form S-01",
  formS02: "Form S-02",
  formS03: "Form S-03",
  formS04: "Form S-04",
  instagram: "Instagram",
  phone: "Nomor Telepon",
  education: "Pendidikan",
};

const documentBlueprint: Array<{ key: string; label: string; target: ParticipantVerificationIssueTarget }> = [
  { key: "guide-form", label: "Panduan / Form Resmi", target: "formS01" },
  { key: "close-up", label: "Foto Close Up", target: "closeUpPhoto" },
  { key: "full-body", label: "Foto Full Body", target: "fullBodyPhoto" },
  { key: "form-s1", label: "Form S-01", target: "formS01" },
  { key: "form-s2", label: "Form S-02", target: "formS02" },
  { key: "form-s3", label: "Form S-03", target: "formS03" },
  { key: "form-s4", label: "Form S-04", target: "formS04" },
];

export const schedule: ScheduleItem[] = [
  { activity: "Pendaftaran Online", date: "1 Februari - 9 April 2026", status: "active" },
  { activity: "Pertemuan Teknis", date: "10 April 2026", status: "upcoming" },
  { activity: "Audisi", date: "11 April 2026", status: "upcoming" },
  { activity: "Pra-karantina", date: "13 April - 24 April 2026", status: "upcoming" },
  { activity: "Karantina", date: "29 April - 1 Mei 2026", status: "upcoming" },
  { activity: "Grand Final", date: "2 Mei 2026", status: "upcoming" },
];

export const winnerCategories: WinnerCategory[] = [
  {
    title: "Encik & Puan Duta Wisata Kota Batam 2026",
    description:
      "Pasangan utama Duta Wisata Kota Batam 2026 yang ditetapkan sebagai representasi resmi pariwisata Kota Batam selama masa jabatan.",
  },
  {
    title: "Encik Duta Wisata Kota Batam 2026",
    description:
      "Peserta putra terbaik dengan nilai tertinggi dari seluruh tahapan seleksi hingga Grand Final.",
  },
  {
    title: "Puan Duta Wisata Kota Batam 2026",
    description:
      "Peserta putri terbaik dengan nilai tertinggi dari seluruh tahapan seleksi hingga Grand Final.",
  },
  {
    title: "1st Runner Up Encik",
    description:
      "Runner Up putra terbaik dalam Pemilihan Duta Wisata Kota Batam 2026.",
  },
  {
    title: "1st Runner Up Puan",
    description:
      "Runner Up putri terbaik dalam Pemilihan Duta Wisata Kota Batam 2026.",
  },
  {
    title: "Duta Favorit Encik",
    description:
      "Encik dengan dukungan Instagram terbanyak dari masyarakat Kota Batam.",
  },
  {
    title: "Duta Favorit Puan",
    description:
      "Puan dengan dukungan Instagram terbanyak dari masyarakat Kota Batam.",
  },
];

export const statusLabelsId: Record<StageStatus, string> = {
  Pending: "Menunggu Verifikasi",
  Verified: "Terverifikasi",
  TechnicalMeeting: "Technical Meeting",
  Rejected: "Ditolak",
  Audition: "Lolos Administrasi - Audisi",
  Top20: "Top 20",
  PreCamp: "Pra-Karantina",
  Camp: "Karantina",
  GrandFinal: "Grand Final",
  Winner: "Juara",
};

export const statusColors: Record<StageStatus, string> = {
  Pending: "#6B7280",
  Verified: "#3B82F6",
  TechnicalMeeting: "#0ea5e9",
  Rejected: "#EF4444",
  Audition: "#8B5CF6",
  Top20: "#C8A24D",
  PreCamp: "#F59E0B",
  Camp: "#10B981",
  GrandFinal: "#C8A24D",
  Winner: "#C8A24D",
};

// =============================================
// MOCK NEWS (ENGLISH KEYS)
// =============================================

export const mockNews: NewsItem[] = [];

// =============================================
// MOCK PARTICIPANTS (NEW FORMAT)
// =============================================

/**
 * Dataset mock utama peserta untuk pengembangan dan pengujian UI/logic.
 */
export const mockParticipants: Participant[] = [];

// =============================================
// MOCK JUDGES (ENGLISH KEYS)
// =============================================

/**
 * Dataset mock akun juri beserta konfigurasi stage penugasan.
 */
export const mockJudges: Judge[] = [];

// =============================================
// MOCK SCORE MAP (OPTIONAL, LIKE FIGMA VERSION)
// =============================================

export const mockStageScores: Record<
  string,
  Record<string, { stage: string; scores: Score[] }>
> = {};

// =============================================
// MOCK SCORE RECORDS (FLAT LIST FOR CONTEXT)
// =============================================

/**
 * Rekaman skor flat (score records) untuk simulasi panel penilaian/admin.
 */
export const mockScoreRecords: ScoreRecord[] = [];

// alias for AppContext earlier (if you want scoreList as ScoreRecord[])
export const mockScores = mockScoreRecords;

/**
 * Catatan perkembangan peserta per stage (mentor/judge/admin/committee).
 */
export const mockParticipantStageNotes: ParticipantStageNote[] = [];

// =============================================
// HELPER FUNCTIONS
// =============================================

/**
 * Helper kompatibilitas untuk menghitung total skor (default stage: Grand Final).
 */
export function calcTotalScore(score: Score, stageName = "Grand Final"): number {
  return calculateStageTotal(score, stageName);
}

/**
 * Menghitung rata-rata skor peserta pada stage tertentu dari data mock.
 */
export function getAverageScore(participantId: string, stage: string): number {
  const stageScores = mockStageScores[participantId]?.[stage]?.scores ?? [];
  if (stageScores.length === 0) return 0;

  const totals = stageScores.map((s) => calcTotalScore(s));
  const avg = totals.reduce((a, b) => a + b, 0) / totals.length;
  return Math.round(avg * 100) / 100;
}





