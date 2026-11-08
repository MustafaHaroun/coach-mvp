import { Component, HostListener, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';
import { CheckInsService } from '../core/check-ins.service';
import { FIELD_TYPE_LABELS, FieldType, FormField } from '../core/models';
import { FormPreview } from './form-preview';

/** Ready-made fields coaches often want. They become normal custom fields. */
const PRESETS: { name: string; field: Omit<FormField, 'id' | 'enabled'> }[] = [
  { name: 'Sleep quality (1–10)', field: { type: 'scale', label: 'How well did you sleep this week?', required: false } },
  { name: 'Energy (1–10)', field: { type: 'scale', label: 'How was your energy this week?', required: false } },
  { name: 'Hunger (1–10)', field: { type: 'scale', label: 'How hungry were you this week?', help: '1 = never hungry, 10 = always hungry', required: false } },
  { name: 'Stress (1–10)', field: { type: 'scale', label: 'How stressed were you this week?', required: false } },
  { name: 'Average daily steps', field: { type: 'number', label: 'Average daily steps', unit: 'steps', required: false } },
  { name: 'Biggest win', field: { type: 'long_text', label: 'What was your biggest win this week?', required: false } },
  { name: 'Biggest struggle', field: { type: 'long_text', label: 'What was your biggest struggle this week?', required: false } },
];

const NEW_FIELD_LABELS: Partial<Record<FieldType, string>> = {
  number: 'New number question',
  scale: 'New 1–10 question',
  yes_no: 'New yes/no question',
  choice: 'New choice question',
  short_text: 'New short question',
  long_text: 'New question',
};

/** Settings → Check-in form: choose, order and edit the fields clients see. */
@Component({
  selector: 'app-check-in-form-editor',
  imports: [FormsModule, RouterLink, FormPreview],
  template: `
    <p><a routerLink="/settings">&larr; Settings</a></p>
    <div class="page-header">
      <div>
        <h1>Check-in form</h1>
        <p class="muted">
          Choose what clients fill in each week. Changes apply to check-ins sent from now on; check-ins already sent
          keep the form they were sent with.
        </p>
      </div>
    </div>

    @if (loadError()) {
      <p class="alert alert--error" role="alert">{{ loadError() }}</p>
    }

    @if (fields(); as list) {
      <div class="layout">
        <div class="editor">
          @if (adherenceOff()) {
            <p class="alert alert--warn" role="status">
              Adherence is switched off. The "low adherence" alert on your home screen won't work for check-ins sent
              without it.
            </p>
          }

          <ol class="fields">
            @for (f of list; track f.id; let i = $index; let first = $first; let last = $last) {
              <li class="card row" [class.row--off]="!f.enabled">
                <div class="row__main">
                  <div class="move">
                    <button type="button" class="icon" (click)="move(i, -1)" [disabled]="first" [attr.aria-label]="'Move ' + f.label + ' up'">▲</button>
                    <button type="button" class="icon" (click)="move(i, 1)" [disabled]="last" [attr.aria-label]="'Move ' + f.label + ' down'">▼</button>
                  </div>
                  <div class="row__text">
                    <span class="row__label">{{ f.label || 'Untitled field' }}</span>
                    <span class="tag">{{ typeLabel(f) }}</span>
                    @if (f.enabled && f.required) { <span class="tag tag--req">Required</span> }
                  </div>
                  <div class="row__actions">
                    <button type="button" class="link-button" (click)="toggleOpen(f.id)" [attr.aria-expanded]="open() === f.id">
                      {{ open() === f.id ? 'Done' : 'Edit' }}
                    </button>
                    @if (isCustom(f)) {
                      <button type="button" class="link-button danger" (click)="remove(i)">Remove</button>
                    } @else if (f.id === 'weight') {
                      <span class="muted small">Always on</span>
                    } @else {
                      <label class="switch" [title]="f.enabled ? 'Switch off' : 'Switch on'">
                        <input type="checkbox" [(ngModel)]="f.enabled" (ngModelChange)="changed()" [attr.aria-label]="'Show ' + f.label" />
                        <span>{{ f.enabled ? 'On' : 'Off' }}</span>
                      </label>
                    }
                  </div>
                </div>

                @if (open() === f.id) {
                  <div class="row__edit">
                    <label class="field">
                      <span>{{ f.type === 'measurement' ? 'Name' : 'Question' }}</span>
                      <input [(ngModel)]="f.label" (ngModelChange)="changed()" maxlength="120" />
                    </label>
                    @if (hasHelp(f)) {
                      <label class="field">
                        <span>Hint <em>(optional, shown under the question)</em></span>
                        <input [(ngModel)]="f.help" (ngModelChange)="changed()" maxlength="200" />
                      </label>
                    }
                    @if (f.type === 'number') {
                      <label class="field">
                        <span>Unit <em>(optional, e.g. steps, hours, L)</em></span>
                        <input [(ngModel)]="f.unit" (ngModelChange)="changed()" maxlength="15" />
                      </label>
                    }
                    @if (f.type === 'choice') {
                      <label class="field">
                        <span>Options <em>(one per line, 2–8)</em></span>
                        <textarea rows="4" [ngModel]="(f.options ?? []).join('\\n')" (ngModelChange)="setOptions(f, $event)"></textarea>
                      </label>
                    }
                    @if (f.type === 'photos') {
                      <div class="field">
                        <span>Photo slots</span>
                        @for (p of f.poses ?? []; track p.key) {
                          <div class="pose">
                            <input type="checkbox" [(ngModel)]="p.enabled" (ngModelChange)="changed()" [attr.aria-label]="'Ask for ' + p.label" />
                            <input [(ngModel)]="p.label" (ngModelChange)="changed()" maxlength="30" [attr.aria-label]="p.key + ' photo name'" />
                          </div>
                        }
                        <small class="muted">Photos are always optional for clients.</small>
                      </div>
                    }
                    @if (f.id === 'weight') {
                      <p class="muted small">
                        Weight is always on and required: the weight chart, reports and "weight stalled" alerts use it.
                      </p>
                    } @else if (f.type !== 'photos') {
                      <label class="checkbox">
                        <input type="checkbox" [(ngModel)]="f.required" (ngModelChange)="changed()" />
                        Clients must answer this
                      </label>
                    }
                  </div>
                }
              </li>
            }
          </ol>

          <div class="add card">
            <h2>Add a field</h2>
            <div class="add__group">
              @for (t of customTypes; track t) {
                <button type="button" class="btn" (click)="add(t)">+ {{ typeLabels[t] }}</button>
              }
            </div>
            <h3>Ready-made</h3>
            <div class="add__group">
              @for (p of presets; track p.name) {
                <button type="button" class="btn" (click)="addPreset(p.field)">+ {{ p.name }}</button>
              }
            </div>
          </div>

          @if (saveError()) {
            <p class="alert alert--error" role="alert">{{ saveError() }}</p>
          }
          @if (saved()) {
            <p class="alert alert--success" role="status">Saved. New check-ins will use this form.</p>
          }

          <div class="bar">
            <button class="btn btn--primary" type="button" (click)="save()" [disabled]="busy() || !dirty()">
              {{ busy() ? 'Saving…' : 'Save form' }}
            </button>
            <button class="btn" type="button" (click)="discard()" [disabled]="busy() || !dirty()">Discard changes</button>
            <button class="link-button" type="button" (click)="resetToDefaults()" [disabled]="busy()">Reset to defaults</button>
            @if (dirty()) { <span class="muted small">Unsaved changes</span> }
          </div>
        </div>

        <aside class="preview">
          <h2>What clients see</h2>
          <app-form-preview [fields]="list" [units]="units()" [coachName]="coachName()" />
        </aside>
      </div>
    } @else if (!loadError()) {
      <p class="muted">Loading…</p>
    }
  `,
  styles: `
    .layout {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 320px;
      gap: 24px;
      align-items: start;
    }
    @media (max-width: 900px) {
      .layout {
        grid-template-columns: 1fr;
      }
    }
    .preview {
      position: sticky;
      top: 16px;
    }
    .fields {
      list-style: none;
      padding: 0;
      margin: 0 0 16px;
      display: grid;
      gap: 8px;
    }
    .row {
      padding: 10px 12px;
    }
    .row--off .row__label {
      color: var(--muted);
      text-decoration: line-through;
    }
    .row__main {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    .row__text {
      flex: 1;
      min-width: 0;
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      align-items: center;
    }
    .row__label {
      font-weight: 600;
      overflow-wrap: anywhere;
    }
    .row__actions {
      display: flex;
      gap: 12px;
      align-items: center;
      flex-shrink: 0;
    }
    .row__edit {
      border-top: 1px solid var(--border);
      margin-top: 10px;
      padding-top: 12px;
    }
    .move {
      display: flex;
      flex-direction: column;
    }
    .icon {
      background: none;
      border: none;
      color: var(--muted);
      cursor: pointer;
      font-size: 0.7rem;
      padding: 2px 6px;
      line-height: 1;
    }
    .icon:disabled {
      opacity: 0.3;
      cursor: default;
    }
    .tag {
      font-size: 0.75rem;
      padding: 1px 8px;
      border-radius: 999px;
      background: var(--border);
      color: var(--muted);
    }
    .tag--req {
      background: var(--accent-soft);
      color: var(--accent);
    }
    .switch {
      display: flex;
      align-items: center;
      gap: 6px;
      cursor: pointer;
      font-weight: 600;
      min-width: 52px;
    }
    .link-button.danger {
      color: var(--danger);
    }
    .small {
      font-size: 0.85rem;
    }
    .pose {
      display: flex;
      gap: 8px;
      align-items: center;
      font-weight: 400;
    }
    .add {
      padding: 16px;
      margin-bottom: 16px;
    }
    .add h3 {
      font-size: 0.95rem;
      margin: 14px 0 8px;
    }
    .add__group {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .add .btn {
      min-height: 36px;
      padding: 0 12px;
      font-size: 0.9rem;
    }
    .bar {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      align-items: center;
      position: sticky;
      bottom: 0;
      background: var(--bg);
      padding: 12px 0;
    }
    .alert--warn {
      background: var(--warn-soft);
      color: var(--warn-text);
    }
  `,
})
export class CheckInFormEditor implements OnInit {
  private readonly service = inject(CheckInsService);
  private readonly auth = inject(AuthService);

  readonly typeLabels = FIELD_TYPE_LABELS;
  readonly customTypes = Object.keys(NEW_FIELD_LABELS) as FieldType[];
  readonly presets = PRESETS;

  readonly fields = signal<FormField[] | null>(null);
  readonly open = signal<string | null>(null);
  readonly busy = signal(false);
  readonly saved = signal(false);
  readonly loadError = signal<string | null>(null);
  readonly saveError = signal<string | null>(null);
  /** Bumped on every edit, so computed values see changes made inside field objects. */
  private readonly version = signal(0);
  private savedJson = '';
  private defaults: FormField[] = [];

  readonly units = computed(() => this.auth.coach()?.unit_system ?? 'metric');
  readonly coachName = computed(() => this.auth.coach()?.business_name || this.auth.coach()?.name || 'Your business');
  readonly dirty = computed(() => {
    this.version();
    return JSON.stringify(this.fields()) !== this.savedJson;
  });
  readonly adherenceOff = computed(() => {
    this.version();
    return this.fields()?.find((f) => f.id === 'adherence')?.enabled === false;
  });

  ngOnInit(): void {
    this.service.checkInForm().subscribe({
      next: (res) => {
        this.defaults = res.defaults;
        this.setFields(res.fields);
      },
      error: () => this.loadError.set('Could not load your check-in form.'),
    });
  }

  /** Warn before leaving the page with unsaved changes. */
  @HostListener('window:beforeunload', ['$event'])
  beforeUnload(event: BeforeUnloadEvent): void {
    if (this.dirty()) event.preventDefault();
  }

  changed(): void {
    this.saved.set(false);
    this.version.update((v) => v + 1);
  }

  isCustom(f: FormField): boolean {
    return f.id.startsWith('c_');
  }

  hasHelp(f: FormField): boolean {
    return this.isCustom(f) || f.type === 'photos' || f.type === 'notes';
  }

  typeLabel(f: FormField): string {
    return f.type === 'number' && f.unit ? `Number (${f.unit})` : FIELD_TYPE_LABELS[f.type];
  }

  toggleOpen(id: string): void {
    this.open.update((current) => (current === id ? null : id));
  }

  move(index: number, by: -1 | 1): void {
    const list = [...this.fields()!];
    const [field] = list.splice(index, 1);
    list.splice(index + by, 0, field);
    this.fields.set(list);
    this.changed();
  }

  remove(index: number): void {
    const field = this.fields()![index];
    if (!confirm(`Remove "${field.label}"? Answers already given stay on old check-ins.`)) return;
    this.fields.set(this.fields()!.filter((_, i) => i !== index));
    this.changed();
  }

  add(type: FieldType): void {
    this.addField({
      type,
      label: NEW_FIELD_LABELS[type] ?? 'New question',
      required: false,
      ...(type === 'choice' ? { options: ['Option 1', 'Option 2'] } : {}),
      ...(type === 'number' ? { unit: '' } : {}),
    });
  }

  addPreset(field: Omit<FormField, 'id' | 'enabled'>): void {
    this.addField({ ...field });
  }

  setOptions(f: FormField, text: string): void {
    f.options = text.split('\n');
    this.changed();
  }

  discard(): void {
    this.setFields(JSON.parse(this.savedJson));
  }

  resetToDefaults(): void {
    if (!confirm('Replace your form with the default one? Your own fields will be removed when you save.')) return;
    this.fields.set(structuredClone(this.defaults));
    this.open.set(null);
    this.changed();
  }

  save(): void {
    const fields = this.fields()!.map((f) =>
      f.type === 'choice' ? { ...f, options: (f.options ?? []).map((o) => o.trim()).filter(Boolean) } : f,
    );
    this.busy.set(true);
    this.saveError.set(null);
    this.service.saveCheckInForm(fields).subscribe({
      next: (res) => {
        this.setFields(res.fields);
        this.saved.set(true);
        this.busy.set(false);
      },
      error: (err) => {
        const e = toApiErrors(err);
        this.saveError.set(Object.values(e.fields)[0] ?? e.message);
        this.busy.set(false);
      },
    });
  }

  private addField(field: Omit<FormField, 'id' | 'enabled'>): void {
    const id = 'c_' + Math.random().toString(36).slice(2, 12).padEnd(8, '0');
    const list = [...this.fields()!];
    // New fields go just above Photos and Notes, which usually close the form.
    const before = list.findIndex((f) => f.id === 'photos');
    list.splice(before === -1 ? list.length : before, 0, { ...field, id, enabled: true } as FormField);
    this.fields.set(list);
    this.open.set(id);
    this.changed();
  }

  private setFields(fields: FormField[]): void {
    this.savedJson = JSON.stringify(fields);
    this.fields.set(structuredClone(fields));
    this.open.set(null);
    this.changed();
  }
}
