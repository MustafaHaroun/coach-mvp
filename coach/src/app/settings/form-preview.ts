import { NgTemplateOutlet } from '@angular/common';
import { Component, computed, input } from '@angular/core';
import { FormField, UnitSystem } from '../core/models';

/**
 * A static picture of the client's check-in form on a phone, built from the
 * same field list the client pages use. Inputs are not interactive.
 */
@Component({
  selector: 'app-form-preview',
  template: `
    <div class="phone" aria-label="Preview of the client's check-in form">
      <div class="screen">
        <p class="eyebrow">{{ coachName() }}</p>
        <h3>Weekly check-in</h3>
        <p class="sub">Hi Alex! Takes about 2 minutes.</p>

        @for (f of visible(); track f.id) {
          <div class="field">
            <div class="label">
              {{ f.label }}
              @if (!f.required && f.type !== 'photos') { <span class="opt">(optional)</span> }
            </div>
            @if (f.help) { <div class="help">{{ f.help }}</div> }

            @switch (f.type) {
              @case ('weight') { <div class="input unit"><span></span><b>{{ weightUnit() }}</b></div> }
              @case ('measurement') { <div class="input unit"><span></span><b>{{ lengthUnit() }}</b></div> }
              @case ('number') { <div class="input unit"><span></span><b>{{ f.unit }}</b></div> }
              @case ('adherence') { <ng-container [ngTemplateOutlet]="scale" /> }
              @case ('scale') { <ng-container [ngTemplateOutlet]="scale" /> }
              @case ('yes_no') {
                <div class="choices two"><span>Yes</span><span>No</span></div>
              }
              @case ('choice') {
                <div class="choices">
                  @for (o of f.options ?? []; track $index) { <span>{{ o }}</span> }
                </div>
              }
              @case ('photos') {
                <div class="photos">
                  @for (p of enabledPoses(f); track p.key) { <span>+ {{ p.label }}</span> }
                </div>
              }
              @case ('short_text') { <div class="input"></div> }
              @default { <div class="input tall"></div> }
            }
          </div>
        }
        <div class="send">Send check-in</div>
      </div>
    </div>

    <ng-template #scale>
      <div class="scale">
        @for (n of [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]; track n) { <span>{{ n }}</span> }
      </div>
    </ng-template>
  `,
  imports: [NgTemplateOutlet],
  styles: `
    .phone {
      width: 300px;
      max-width: 100%;
      border: 10px solid #1f2329;
      border-radius: 36px;
      background: #f6f7f9;
      color: #1c2430;
      overflow: hidden;
      box-shadow: 0 8px 24px rgb(0 0 0 / 0.15);
    }
    .screen {
      height: 560px;
      overflow-y: auto;
      padding: 18px 14px;
      font-size: 13px;
    }
    .eyebrow {
      color: #1f7a5a;
      font-weight: 600;
      margin: 0;
      font-size: 11px;
    }
    h3 {
      margin: 2px 0;
      font-size: 17px;
    }
    .sub {
      margin: 0 0 14px;
      color: #5e6a7a;
    }
    .field {
      background: #fff;
      border: 1px solid #dde2e8;
      border-radius: 10px;
      padding: 10px;
      margin-bottom: 8px;
    }
    .label {
      font-weight: 600;
      margin-bottom: 6px;
    }
    .opt {
      color: #5e6a7a;
      font-weight: 400;
    }
    .help {
      color: #5e6a7a;
      font-size: 11px;
      margin: -2px 0 6px;
    }
    .input {
      height: 30px;
      border: 1px solid #dde2e8;
      border-radius: 6px;
    }
    .input.tall {
      height: 50px;
    }
    .unit {
      display: flex;
      align-items: center;
      justify-content: flex-end;
      padding: 0 8px;
      color: #5e6a7a;
    }
    .scale {
      display: grid;
      grid-template-columns: repeat(5, 1fr);
      gap: 4px;
    }
    .scale span,
    .choices span,
    .photos span {
      border: 1px solid #dde2e8;
      border-radius: 6px;
      text-align: center;
      padding: 5px 2px;
      font-weight: 600;
    }
    .choices {
      display: grid;
      gap: 4px;
    }
    .choices.two {
      grid-template-columns: 1fr 1fr;
    }
    .photos {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 4px;
    }
    .photos span {
      aspect-ratio: 3 / 4;
      display: grid;
      place-items: center;
      border-style: dashed;
      color: #5e6a7a;
      font-size: 11px;
    }
    .send {
      background: #1f7a5a;
      color: #fff;
      text-align: center;
      font-weight: 700;
      border-radius: 10px;
      padding: 10px;
      margin-top: 12px;
    }
  `,
})
export class FormPreview {
  readonly fields = input.required<FormField[]>();
  readonly units = input<UnitSystem>('metric');
  readonly coachName = input('Your business');

  readonly visible = computed(() => this.fields().filter((f) => f.enabled));
  readonly weightUnit = computed(() => (this.units() === 'imperial' ? 'lb' : 'kg'));
  readonly lengthUnit = computed(() => (this.units() === 'imperial' ? 'in' : 'cm'));

  enabledPoses(f: FormField) {
    return (f.poses ?? []).filter((p) => p.enabled);
  }
}

