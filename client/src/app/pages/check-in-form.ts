import { DatePipe, DecimalPipe, NgTemplateOutlet } from '@angular/common';
import { RouterLink } from '@angular/router';
import { Component, OnInit, computed, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { clearDraft, draftKey, loadDraft, saveDraft } from '../core/draft';
import { FormField, LinkInfo, LinkService, errorMessage, fieldErrors } from '../core/link.service';
import { resizePhoto } from '../core/resize-photo';
import { lengthUnit, toCm, toKg, weightUnit } from '../core/units';

/** Everything the client typed, keyed by field id. Saved on the phone as a draft. */
type Values = Record<string, number | string | boolean | null | undefined>;

type PhotoState = 'empty' | 'uploading' | 'done' | 'error';

/**
 * The weekly check-in, built from the fields the coach chose
 * (the copy stored with this check-in, so later edits don't change it).
 */
@Component({
  selector: 'app-check-in-form',
  imports: [FormsModule, DatePipe, DecimalPipe, NgTemplateOutlet, RouterLink],
  template: `
    <header class="intro">
      <p class="eyebrow">{{ info().coach_name }}</p>
      <h1>Weekly check-in</h1>
      <p class="muted">Hi {{ info().client_first_name }}! Week of {{ info().check_in!.due_date | date: 'EEEE d MMMM' }}.</p>
    </header>

    @if (info().nutrition; as n) {
      <p class="card nutrition-line">
        @if (n.average?.calories) {
          Your nutrition this week: <strong>{{ n.average!.calories | number }} kcal</strong> average
          @if (n.mode === 'day') { ({{ n.days_logged }} of 7 days logged) }.
        } @else {
          No nutrition logged this week yet.
        }
        <a [routerLink]="['/h', token()]">Log missing days</a>
      </p>
    }

    <form class="card" (input)="persist()" (change)="persist()" (ngSubmit)="submit()" novalidate>
      @for (f of fields(); track f.id) {
        @switch (f.type) {
          @case ('photos') {
            <fieldset class="field">
              <legend>{{ f.label }} <em>(optional)</em></legend>
              @if (f.help) { <p class="hint">{{ f.help }}</p> }
              <div class="photos">
                @for (pose of enabledPoses(f); track pose.key) {
                  <label class="photo" [class.is-done]="photoState()[pose.key] === 'done'">
                    <input type="file" accept="image/*" (change)="pickPhoto(pose.key, $event)" [attr.aria-label]="'Add ' + pose.label + ' photo'" />
                    @if (previews()[pose.key]; as src) {
                      <img [src]="src" [alt]="pose.label + ' photo'" />
                    }
                    <span class="photo__label">
                      @switch (photoState()[pose.key]) {
                        @case ('uploading') { Uploading… }
                        @case ('done') { ✓ {{ pose.label }} }
                        @case ('error') { Try again }
                        @default { + {{ pose.label }} }
                      }
                    </span>
                  </label>
                }
              </div>
            </fieldset>
          }
          @case ('adherence') { <ng-container [ngTemplateOutlet]="scale" [ngTemplateOutletContext]="{ f: f, low: 'not at all', high: 'perfectly' }" /> }
          @case ('scale') { <ng-container [ngTemplateOutlet]="scale" [ngTemplateOutletContext]="{ f: f, low: 'low', high: 'high' }" /> }
          @case ('yes_no') {
            <fieldset class="field">
              <legend>{{ f.label }} @if (!f.required) { <em>(optional)</em> }</legend>
              @if (f.help) { <p class="hint">{{ f.help }}</p> }
              <div class="choices choices--2">
                <label class="choice" [class.is-selected]="v[f.id] === true">
                  <input type="radio" [name]="f.id" [attr.name]="f.id" [value]="true" [(ngModel)]="v[f.id]" /> Yes
                </label>
                <label class="choice" [class.is-selected]="v[f.id] === false">
                  <input type="radio" [name]="f.id" [attr.name]="f.id" [value]="false" [(ngModel)]="v[f.id]" /> No
                </label>
              </div>
            </fieldset>
          }
          @case ('choice') {
            <fieldset class="field">
              <legend>{{ f.label }} @if (!f.required) { <em>(optional)</em> }</legend>
              @if (f.help) { <p class="hint">{{ f.help }}</p> }
              <div class="choices">
                @for (o of f.options ?? []; track o) {
                  <label class="choice choice--wide" [class.is-selected]="v[f.id] === o">
                    <input type="radio" [name]="f.id" [attr.name]="f.id" [value]="o" [(ngModel)]="v[f.id]" /> {{ o }}
                  </label>
                }
              </div>
            </fieldset>
          }
          @case ('short_text') {
            <label class="field">
              <span>{{ f.label }} @if (!f.required) { <em>(optional)</em> }</span>
              @if (f.help) { <small class="hint">{{ f.help }}</small> }
              <input [name]="f.id" [attr.name]="f.id" [(ngModel)]="v[f.id]" maxlength="200" />
            </label>
          }
          @case ('long_text') { <ng-container [ngTemplateOutlet]="longText" [ngTemplateOutletContext]="{ f: f }" /> }
          @case ('notes') { <ng-container [ngTemplateOutlet]="longText" [ngTemplateOutletContext]="{ f: f }" /> }
          @default {
            <!-- weight, measurement, number: a number with its unit -->
            <label class="field">
              <span>{{ f.label }} @if (!f.required) { <em>(optional)</em> }</span>
              @if (f.help) { <small class="hint">{{ f.help }}</small> }
              <span class="unit-input">
                <input type="number" inputmode="decimal" step="any" [name]="f.id" [attr.name]="f.id" [(ngModel)]="v[f.id]" />
                <span>{{ unitFor(f) }}</span>
              </span>
            </label>
          }
        }
      }

      @if (error()) {
        <p class="alert" role="alert">{{ error() }}</p>
      }

      <button class="btn" type="submit" [disabled]="busy() || uploading()">
        {{ busy() ? 'Sending…' : uploading() ? 'Waiting for photos…' : 'Send check-in' }}
      </button>
    </form>

    <ng-template #scale let-f="f" let-low="low" let-high="high">
      <fieldset class="field">
        <legend>{{ f.label }} @if (!f.required) { <em>(optional)</em> }</legend>
        @if (f.help) { <p class="hint">{{ f.help }}</p> }
        <div class="choices choices--5">
          @for (n of scaleValues; track n) {
            <label class="choice" [class.is-selected]="v[f.id] === n">
              <input type="radio" [name]="f.id" [attr.name]="f.id" [value]="n" [(ngModel)]="v[f.id]" /> {{ n }}
            </label>
          }
        </div>
        <div class="scale-hint"><span>1 = {{ low }}</span><span>10 = {{ high }}</span></div>
      </fieldset>
    </ng-template>

    <ng-template #longText let-f="f">
      <label class="field">
        <span>{{ f.label }} @if (!f.required) { <em>(optional)</em> }</span>
        <textarea [name]="f.id" [attr.name]="f.id" rows="4" [(ngModel)]="v[f.id]" [placeholder]="f.help ?? ''" maxlength="2000"></textarea>
      </label>
    </ng-template>
  `,
  styles: `
    .nutrition-line {
      font-size: 0.95rem;
      margin-bottom: 16px;
    }
    .nutrition-line a {
      display: inline-block;
      margin-left: 4px;
    }
    .hint {
      display: block;
      font-weight: 400;
      font-size: 0.9rem;
      color: var(--muted);
      margin: -4px 0 4px;
    }
    .choices--2 {
      grid-template-columns: 1fr 1fr;
    }
    .scale-hint {
      display: flex;
      justify-content: space-between;
      font-size: 0.85rem;
      font-weight: 400;
      color: var(--muted);
      margin-top: 6px;
    }
    .photos {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 10px;
    }
    .photo {
      position: relative;
      aspect-ratio: 3 / 4;
      border: 2px dashed var(--border);
      border-radius: 12px;
      display: grid;
      place-items: center;
      overflow: hidden;
      cursor: pointer;
      font-weight: 600;
      color: var(--muted);
      text-align: center;
    }
    .photo.is-done {
      border-style: solid;
      border-color: var(--accent);
    }
    .photo input {
      position: absolute;
      inset: 0;
      opacity: 0;
      cursor: pointer;
    }
    .photo img {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    .photo__label {
      position: relative;
      background: var(--surface);
      padding: 2px 8px;
      border-radius: 999px;
      font-size: 0.85rem;
    }
  `,
})
export class CheckInForm implements OnInit {
  private readonly api = inject(LinkService);

  readonly token = input.required<string>();
  readonly info = input.required<LinkInfo>();
  readonly done = output<void>();

  readonly scaleValues = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];
  readonly fields = computed(() => this.info().check_in?.fields ?? []);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly photoState = signal<Record<string, PhotoState>>({});
  readonly previews = signal<Record<string, string>>({});
  readonly uploading = computed(() => Object.values(this.photoState()).includes('uploading'));

  v: Values = {};

  private get key(): string {
    return draftKey('check-in', this.info().client_key ?? this.token());
  }

  ngOnInit(): void {
    this.v = { ...(loadDraft<Values>(this.key) ?? {}) };
    // Photos uploaded earlier (e.g. before the page was closed) are already with the coach.
    const state: Record<string, PhotoState> = {};
    for (const pose of this.info().check_in?.photos ?? []) state[pose] = 'done';
    this.photoState.set(state);
  }

  persist(): void {
    saveDraft(this.key, this.v);
  }

  enabledPoses(f: FormField) {
    return (f.poses ?? []).filter((p) => p.enabled);
  }

  unitFor(f: FormField): string {
    const units = this.info().unit_system;
    if (f.type === 'weight') return weightUnit(units);
    if (f.type === 'measurement') return lengthUnit(units);
    return f.unit ?? '';
  }

  async pickPhoto(pose: string, event: Event): Promise<void> {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) return;

    this.photoState.update((s) => ({ ...s, [pose]: 'uploading' }));
    this.error.set(null);
    try {
      const blob = await resizePhoto(file);
      this.previews.update((p) => ({ ...p, [pose]: URL.createObjectURL(blob) }));
      await this.api.uploadPhoto(this.token(), pose, blob);
      this.photoState.update((s) => ({ ...s, [pose]: 'done' }));
    } catch (err) {
      this.photoState.update((s) => ({ ...s, [pose]: 'error' }));
      this.error.set(errorMessage(err));
    }
  }

  async submit(): Promise<void> {
    const missing = this.fields().find((f) => f.required && f.type !== 'photos' && this.isEmpty(this.v[f.id]));
    if (missing) {
      this.error.set(`Please answer "${missing.label}".`);
      return;
    }

    this.busy.set(true);
    this.error.set(null);
    try {
      await this.api.submitCheckIn(this.token(), this.payload());
      clearDraft(this.key);
      this.done.emit();
    } catch (err) {
      this.error.set(Object.values(fieldErrors(err))[0] ?? errorMessage(err));
    } finally {
      this.busy.set(false);
    }
  }

  /** Built-in fields go to their own keys (in metric); the coach's own fields go under "answers". */
  private payload(): Record<string, unknown> {
    const units = this.info().unit_system;
    const body: Record<string, unknown> = {};
    const measurements: Record<string, number> = {};
    const answers: Record<string, unknown> = {};

    for (const f of this.fields()) {
      const value = this.v[f.id];
      if (this.isEmpty(value)) continue;

      switch (f.type) {
        case 'weight':
          body['weight_kg'] = toKg(Number(value), units);
          break;
        case 'adherence':
          body['adherence'] = Number(value);
          break;
        case 'measurement':
          measurements[`${f.id}_cm`] = toCm(Number(value), units);
          break;
        case 'notes':
          body['notes'] = String(value).trim();
          break;
        case 'photos':
          break;
        case 'number':
        case 'scale':
          answers[f.id] = Number(value);
          break;
        case 'yes_no':
          answers[f.id] = value === true || value === 'true';
          break;
        default:
          answers[f.id] = String(value).trim();
      }
    }

    return { ...body, measurements, answers };
  }

  private isEmpty(value: unknown): boolean {
    return value === null || value === undefined || (typeof value === 'string' && value.trim() === '');
  }
}
