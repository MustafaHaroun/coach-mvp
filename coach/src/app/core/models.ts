export type UnitSystem = 'metric' | 'imperial';
export type ClientGoal = 'lose_fat' | 'maintain' | 'build_muscle';
export type ClientStatus = 'onboarding' | 'active' | 'paused';

export interface BillingState {
  state: 'trial' | 'active' | 'grace' | 'read_only';
  reason: 'trial_ended' | 'payment_failed' | 'canceled' | null;
  trial_ends_at: string | null;
  grace_ends_at: string | null;
  read_only_since: string | null;
  deletes_at: string | null;
  subscribed: boolean;
}

export interface BillingQuote {
  interval: 'month' | 'year';
  seats: number;
  included_seats: number;
  extra_seats: number;
  base_cents: number;
  extra_seat_cents: number;
  total_cents: number;
  currency: string;
}

export interface BillingOverview {
  status: BillingState;
  seats: number;
  quotes: { month: BillingQuote; year: BillingQuote };
  subscription: {
    status: string;
    interval: 'month' | 'year' | null;
    renews_at: string | null;
    cancel_at_period_end: boolean;
    card_last_four: string | null;
    card_brand: string | null;
    currency: string;
  } | null;
}

export interface Coach {
  id: number;
  name: string;
  email: string;
  business_name: string | null;
  timezone: string;
  unit_system: UnitSystem;
  seat_count: number;
  billing: BillingState;
}

export interface Client {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  goal: ClientGoal;
  start_date: string | null;
  status: ClientStatus;
  notes: string | null;
  timezone: string | null;
  check_in_day: number | null;
  sex: 'male' | 'female' | 'other' | null;
  birth_date: string | null;
  height_cm: number | null;
  activity_level: string | null;
  consented_at: string | null;
  deletion_requested?: boolean;
  archived_at: string | null;
  created_at: string;
  updated_at: string;
}

export type ClientInput = Pick<
  Client,
  'name' | 'email' | 'phone' | 'goal' | 'start_date' | 'notes' | 'timezone' | 'check_in_day'
> & { status?: ClientStatus };

export type CheckInStatus = 'pending' | 'submitted' | 'reviewed' | 'missed';
export type Pose = 'front' | 'side' | 'back';
export const POSES: Pose[] = ['front', 'side', 'back'];

export interface Photo {
  id: number;
  pose: Pose;
  url: string; // signed, valid for 10 minutes
  width: number;
  height: number;
}

export interface Measurements {
  waist_cm?: number;
  hips_cm?: number;
  chest_cm?: number;
}

/** One field on the coach's check-in form (see api/app/Support/CheckInForm.php). */
export type FieldType =
  | 'weight'
  | 'adherence'
  | 'measurement'
  | 'photos'
  | 'notes'
  | 'number'
  | 'scale'
  | 'yes_no'
  | 'choice'
  | 'short_text'
  | 'long_text';

export interface FormField {
  id: string;
  type: FieldType;
  label: string;
  help?: string | null;
  required: boolean;
  enabled: boolean;
  unit?: string;
  options?: string[];
  poses?: { key: Pose; label: string; enabled: boolean }[];
}

export const CUSTOM_FIELD_TYPES: FieldType[] = ['number', 'scale', 'yes_no', 'choice', 'short_text', 'long_text'];

export const FIELD_TYPE_LABELS: Record<FieldType, string> = {
  weight: 'Weight',
  adherence: 'Adherence 1–10',
  measurement: 'Measurement',
  photos: 'Photos',
  notes: 'Notes',
  number: 'Number',
  scale: '1–10 scale',
  yes_no: 'Yes / No',
  choice: 'Choice',
  short_text: 'Short text',
  long_text: 'Long text',
};

export interface CheckIn {
  id: number;
  client?: { id: number; name: string };
  due_date: string;
  status: CheckInStatus;
  weight_kg: number | null;
  measurements: Measurements;
  adherence: number | null;
  notes: string | null;
  submitted_at: string | null;
  reviewed_at: string | null;
  coach_reply: string | null;
  reply_sent_at: string | null;
  photos_count?: number;
  photos?: Photo[];
  /** The fields this check-in was sent with, as the client saw them. */
  form?: FormField[];
  /** Answers to the coach's own fields, keyed by field id. */
  answers?: Record<string, number | boolean | string>;
}

/** The weekly schedule for one client, as the API explains it. */
export interface CheckInSchedule {
  check_in_day: number | null;
  timezone: string;
  send_hour: number;
  /** Next scheduled email, in the client's time zone (e.g. "2026-11-11T08:00:00+01:00"); null if none. */
  next_at: string | null;
  next_is_today: boolean;
  can_send_now: boolean;
  cannot_send_reason: string | null;
}

export interface WeightPoint {
  date: string;
  weight_kg: number;
  source: 'intake' | 'check_in';
}

export interface Suggestion {
  calories: number;
  protein_g: number;
  carbs_g: number;
  fat_g: number;
  bmr: number;
  maintenance: number;
  inputs: { sex: string; age: number; height_cm: number; weight_kg: number; activity_level: string; goal: string };
}

export interface Intake {
  id: number;
  answers: Record<string, string | number>;
  weight_kg: number;
  measurements: Measurements;
  suggestion: Suggestion;
  consent_version: string;
  consented_at: string;
  approved_at: string | null;
  submitted_at: string;
}

export interface Target {
  id: number;
  calories: number;
  protein_g: number;
  carbs_g: number;
  fat_g: number;
  source: string;
  note: string | null;
  approved_at: string;
}

export interface AttentionSettings {
  missed_check_in_hours: number;
  weight_stall_kg: number;
  low_adherence_below: number;
}

export type AttentionReason = 'missed_check_in' | 'weight_stalled' | 'low_adherence' | 'target_suggestion';

export interface AttentionFlag {
  reason: AttentionReason;
  since: string;
  check_in_id: number;
  can_resend?: boolean;
  detail: {
    due_date?: string;
    hours?: number;
    status?: string;
    from_kg?: number;
    to_kg?: number;
    from_date?: string;
    to_date?: string;
    adherence?: number;
    from_calories?: number;
    to_calories?: number;
    rule?: string;
  };
}

export interface AttentionRow {
  client: { id: number; name: string; goal: ClientGoal };
  flags: AttentionFlag[];
}

export interface MacroValues {
  calories: number | null;
  protein_g: number | null;
  carbs_g: number | null;
  fat_g: number | null;
}

export interface NutritionSummary {
  weeks: { week_start: string; mode: 'day' | 'week'; days_logged: number; average: MacroValues | null }[];
  daily: ({ date: string } & MacroValues)[];
  target: Target | null;
}

export interface Macros {
  calories: number;
  protein_g: number;
  carbs_g: number;
  fat_g: number;
}

export type SuggestionRuleName = 'fat_loss_stall' | 'fat_loss_fast' | 'gain_stall' | 'gain_fast';

export interface Suggestion {
  id: number;
  rule: SuggestionRuleName;
  status: 'pending' | 'approved' | 'dismissed' | 'superseded';
  current: Macros;
  proposed: Macros;
  reason: {
    from_kg: number;
    to_kg: number;
    from_date: string;
    to_date: string;
    change_kg: number;
    pct_per_week: number;
    avg_adherence: number | null;
    goal: ClientGoal;
  };
  hit_minimum: boolean;
  check_in_id: number | null;
  created_at: string;
}

export interface TargetsOverview {
  current: Target | null;
  history: Target[];
  suggestion: Suggestion | null;
  minimums_set: boolean;
}

export interface Report {
  id: number;
  period_from: string;
  period_to: string;
  summary: string | null;
  status: 'queued' | 'ready' | 'failed';
  size_bytes: number | null;
  shared_at: string | null;
  created_at: string;
}

export interface MessageTemplate {
  id: number;
  name: string;
  body: string;
}

export interface ScheduledMessage {
  id: number;
  subject: string;
  body: string;
  send_at: string;
  status: 'scheduled' | 'sent' | 'cancelled';
  sent_at: string | null;
  recipients: { id: number; name: string }[];
}

export interface SuggestionRuleSettings {
  enabled: boolean;
  calories: number;
  max_loss_kg?: number;
  min_gain_kg?: number;
  min_adherence?: number;
  max_pct_per_week?: number;
}

export interface CoachingSettings {
  reminder_offsets_hours: number[];
  require_device_code: boolean;
  attention: AttentionSettings;
  min_calories: number | null;
  min_fat_g: number | null;
  suggestion_rules: Record<SuggestionRuleName, SuggestionRuleSettings>;
  formula: {
    activity_factors: Record<string, number>;
    goal_adjustment_percent: Record<ClientGoal, number>;
    protein_g_per_kg: number;
    fat_percent: number;
  };
}

export interface DeletionRequestItem {
  id: number;
  client: { id: number; name: string };
  requested_at: string;
}

export const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

export const ACTIVITY_LABELS: Record<string, string> = {
  sedentary: 'Sedentary',
  light: 'Lightly active',
  moderate: 'Moderately active',
  active: 'Very active',
  very_active: 'Extremely active',
};

export const INTAKE_ANSWER_LABELS: Record<string, string> = {
  goal_details: 'What they want to achieve',
  target_weight_kg: 'Target weight',
  medical_conditions: 'Medical conditions',
  medications: 'Medications',
  injuries: 'Injuries',
  diet_history: 'Diet history',
  diet_style: 'Diet style',
  allergies: 'Allergies / intolerances',
  dislikes: 'Foods they dislike',
  meals_per_day: 'Meals per day',
};

export interface Paginated<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number };
}

export const GOAL_LABELS: Record<ClientGoal, string> = {
  lose_fat: 'Lose fat',
  maintain: 'Maintain',
  build_muscle: 'Build muscle',
};

export const STATUS_LABELS: Record<ClientStatus, string> = {
  onboarding: 'Onboarding',
  active: 'Active',
  paused: 'Paused',
};

/**
 * IANA time zones for select boxes. Browsers leave out "UTC" (the default for
 * new coaches), so it is added. Some browsers use older names such as
 * Asia/Calcutta; the API accepts those too.
 */
export const TIME_ZONES: string[] = ['UTC', ...Intl.supportedValuesOf('timeZone').filter((tz) => tz !== 'UTC')];
