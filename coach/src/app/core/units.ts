import { UnitSystem } from './models';

/** All data is stored metric. These helpers only change how numbers are shown. */

const KG_TO_LB = 2.20462;
const CM_TO_IN = 0.393701;

export function weightValue(kg: number, units: UnitSystem): number {
  return units === 'imperial' ? Math.round(kg * KG_TO_LB * 10) / 10 : Math.round(kg * 10) / 10;
}

export function formatWeight(kg: number | null | undefined, units: UnitSystem): string {
  if (kg === null || kg === undefined) return '—';
  return `${weightValue(kg, units)} ${units === 'imperial' ? 'lb' : 'kg'}`;
}

export function formatLength(cm: number | null | undefined, units: UnitSystem): string {
  if (cm === null || cm === undefined) return '—';
  return units === 'imperial' ? `${Math.round(cm * CM_TO_IN * 10) / 10} in` : `${cm} cm`;
}

export function formatWeightChange(kg: number, units: UnitSystem): string {
  const value = weightValue(Math.abs(kg), units);
  const sign = kg > 0 ? '+' : kg < 0 ? '−' : '±';
  return `${sign}${value} ${units === 'imperial' ? 'lb' : 'kg'}`;
}
