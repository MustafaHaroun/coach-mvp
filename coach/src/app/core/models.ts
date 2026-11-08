export type UnitSystem = 'metric' | 'imperial';
export type ClientGoal = 'lose_fat' | 'maintain' | 'build_muscle';
export type ClientStatus = 'onboarding' | 'active' | 'paused';

export interface Coach {
  id: number;
  name: string;
  email: string;
  business_name: string | null;
  timezone: string;
  unit_system: UnitSystem;
  seat_count: number;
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
  archived_at: string | null;
  created_at: string;
  updated_at: string;
}

export type ClientInput = Pick<
  Client,
  'name' | 'email' | 'phone' | 'goal' | 'start_date' | 'notes' | 'timezone'
> & { status?: ClientStatus };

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
