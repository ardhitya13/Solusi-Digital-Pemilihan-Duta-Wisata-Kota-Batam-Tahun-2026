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
  | "Rejected"
  | "Audition"
  | "Top20"
  | "PreCamp"
  | "Camp"
  | "GrandFinal"
  | "Winner";

export type ScheduleStatus = "active" | "upcoming" | "done";

export type CriteriaKey =
  | "tourismKnowledge"
  | "publicSpeaking"
  | "leadership"
  | "workProgram"
  | "english";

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

  // short preview for card list
  excerpt: string;

  // LONG article content
  body: NewsBlock[];
}

export interface Score {
  tourismKnowledge: number;
  publicSpeaking: number;
  leadership: number;
  workProgram: number;
  english: number;
}

export interface ParticipantScore {
  judgeId: string;
  judgeName: string;
  stage: string;
  score: Score;
  submittedAt: string; // ISO datetime
}

export interface Participant {
  id: string;
  number: string; // ex: ECK-001
  name: string;
  gender: Gender;

  nationalId: string; // NIK
  birthPlace: string;
  birthDate: string; // yyyy-mm-dd
  heightCm: number;

  education: string;
  instagram: string;
  phone: string;
  email: string;

  photo: string;
  status: StageStatus;
  submittedToAdmin?: boolean;
  rejectionReason?: string;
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
  avatar: string;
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
  score: Score;
  totalScore: number;
  submittedAt: string;
}

// =============================================
// CONSTANTS
// =============================================

const malePhoto =
  "https://images.unsplash.com/photo-1648448942225-7aa06c7e8f79?w=400&q=80";
const femalePhoto =
  "https://images.unsplash.com/photo-1642629428997-422b3181aedd?w=400&q=80";

/**
 * Urutan tahapan seleksi utama.
 */
export const stages = ["Audition", "Pre-Camp", "Camp", "Grand Final"];

/**
 * Daftar kriteria penilaian default beserta bobotnya.
 */
export const criteriaList: CriteriaItem[] = [
  {
    key: "tourismKnowledge",
    label: "Pengetahuan Pariwisata & Kebudayaan",
    weight: 25,
  },
  { key: "publicSpeaking", label: "Public Speaking & Kepribadian", weight: 25 },
  { key: "leadership", label: "Jiwa Kepemimpinan & Kemitraan", weight: 20 },
  { key: "workProgram", label: "Program Kerja", weight: 15 },
  { key: "english", label: "Bahasa Inggris (Aktif & Pasif)", weight: 15 },
];

export const schedule: ScheduleItem[] = [
  { activity: "Online Registration", date: "1 Februari – 1 April 2026", status: "active" },
  { activity: "Technical Meeting", date: "2 April 2026", status: "upcoming" },
  { activity: "Audition", date: "4 April 2026", status: "upcoming" },
  { activity: "Pre-Camp", date: "6 – 17 April 2026", status: "upcoming" },
  { activity: "Camp", date: "22 – 24 April 2026", status: "upcoming" },
  { activity: "Grand Final", date: "25 April 2026", status: "upcoming" },
];

export const winnerCategories: WinnerCategory[] = [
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
  Rejected: "Ditolak",
  Audition: "Lolos Administrasi – Audisi",
  Top20: "Top 20",
  PreCamp: "Pra-Karantina",
  Camp: "Karantina",
  GrandFinal: "Grand Final",
  Winner: "Juara",
};

export const statusColors: Record<StageStatus, string> = {
  Pending: "#6B7280",
  Verified: "#3B82F6",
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

export const mockParticipants: Participant[] = [];

// =============================================
// MOCK JUDGES (ENGLISH KEYS)
// =============================================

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

export const mockScoreRecords: ScoreRecord[] = [];

// alias for AppContext earlier (if you want scoreList as ScoreRecord[])
export const mockScores = mockScoreRecords;

// =============================================
// HELPER FUNCTIONS
// =============================================

/**
 * Menghitung total skor berbobot berdasarkan kriteria aktif.
 */
export function calcTotalScore(score: Score): number {
  let total = 0;

  for (const c of criteriaList) {
    const value = score[c.key];
    total += (value * c.weight) / 100;
  }

  return Math.round(total * 100) / 100;
}

/**
 * Menghitung rata-rata skor peserta pada stage tertentu.
 * Jika belum ada data skor, fungsi mengembalikan nilai fallback simulasi.
 */
export function getAverageScore(participantId: string, stage: string): number {
  const stageScores = mockStageScores[participantId]?.[stage]?.scores ?? [];
  if (stageScores.length === 0) return 0;

  const totals = stageScores.map((s) => calcTotalScore(s));
  const avg = totals.reduce((a, b) => a + b, 0) / totals.length;
  return Math.round(avg * 100) / 100;
}

