"use client";

import { apiRequest } from "./api";

export type AssessmentCriterion = { criterion_key: string; criterion_name: string; criterion_weight: string; sort_order: number };
export type AssessmentStage = {
  stage: "Audition" | "Pre Camp" | "Camp" | "Grand Final";
  assessment_mode: "numeric" | "notes" | null;
  stage_weight: string | null;
  criteria: AssessmentCriterion[];
  eligible_participant_ids: string[];
  criteria_saved: boolean;
  config_version: number;
  can_edit: boolean;
  can_submit: boolean;
  can_write_note: boolean;
  ready: boolean;
  locked_at: string | null;
  start_at: string | null;
  end_at: string | null;
  lock_reason: string | null;
  assignments: Array<{judge_user_id: number; judge_name: string; judge_type: string; permission: "official" | "notes"}>;
};
export type AssessmentConfiguration = {
  formula_version: "legacy" | "direct_v1";
  version: number;
  weights_saved: boolean;
  can_edit_weights: boolean;
  stages: AssessmentStage[];
};

const root = (id: number) => `/super-admin/assessment/editions/${id}`;
export const fetchAssessmentConfiguration = (token: string, id: number) => apiRequest<{data: AssessmentConfiguration}>(root(id), {token});
export const saveAssessmentWeights = (token: string, id: number, body: { version: number; stages: Array<{ stage: string; assessment_mode: string; stage_weight: string }> }) =>
  apiRequest<{data: AssessmentConfiguration}>(`${root(id)}/weights`, {method: "PUT", token, body});
export const saveAssessmentCriteria = (token: string, id: number, stage: string, body: { version: number; criteria: Array<{ criterion_key?: string; criterion_name: string; criterion_weight: string }> }) =>
  apiRequest<{data: AssessmentConfiguration}>(`${root(id)}/stages/${encodeURIComponent(stage)}/criteria`, {method: "PUT", token, body});
export const saveAssessmentRoster = (token: string, id: number, stage: string, body: { version: number; assignments: Array<{ judge_user_id: number; permission: "official" | "notes" }> }) =>
  apiRequest<{data: AssessmentConfiguration}>(`${root(id)}/stages/${encodeURIComponent(stage)}/assignments`, {method: "PUT", token, body});
export const saveAssessmentSchedule = (token: string, id: number, stage: string, body: { version: number; start_at: string; end_at: string }) =>
  apiRequest<{data: AssessmentConfiguration}>(`${root(id)}/stages/${encodeURIComponent(stage)}/schedule`, {method: "PUT", token, body});
