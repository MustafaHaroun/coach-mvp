import { Units } from './link.service';

/** Clients type in their own units; the API always gets metric. */
export const LB_PER_KG = 2.20462;
export const CM_PER_IN = 2.54;

export function toKg(value: number, units: Units): number {
  return units === 'imperial' ? Math.round((value / LB_PER_KG) * 100) / 100 : value;
}

export function toCm(value: number, units: Units): number {
  return units === 'imperial' ? Math.round(value * CM_PER_IN * 10) / 10 : value;
}

export function weightUnit(units: Units): string {
  return units === 'imperial' ? 'lb' : 'kg';
}

export function lengthUnit(units: Units): string {
  return units === 'imperial' ? 'in' : 'cm';
}
