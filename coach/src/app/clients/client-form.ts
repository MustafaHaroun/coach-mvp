import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { ApiErrors, toApiErrors } from '../core/api-errors';
import { ClientsService } from '../core/clients.service';
import {
  ClientGoal,
  ClientInput,
  ClientStatus,
  GOAL_LABELS,
  STATUS_LABELS,
  TIME_ZONES,
  WEEKDAYS,
} from '../core/models';

/** Used for both "Add client" (/clients/new) and "Edit client" (/clients/:id/edit). */
@Component({
  selector: 'app-client-form',
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <p><a [routerLink]="isEdit() ? ['/clients', id()] : ['/clients']">&larr; Back</a></p>
    <h1>{{ isEdit() ? 'Edit client' : 'Add client' }}</h1>

    @if (loading()) {
      <p class="muted">Loading…</p>
    } @else {
      <form class="card form-card" [formGroup]="form" (ngSubmit)="submit()" novalidate>
        @if (errors()?.message; as message) {
          <p class="alert alert--error" role="alert">{{ message }}</p>
        }

        <div class="grid-2">
          <label class="field">
            <span>Name</span>
            <input formControlName="name" required />
            @if (errors()?.fields?.['name']; as e) { <small class="field__error">{{ e }}</small> }
          </label>
          <label class="field">
            <span>Email</span>
            <input type="email" formControlName="email" required />
            @if (errors()?.fields?.['email']; as e) { <small class="field__error">{{ e }}</small> }
          </label>
          <label class="field">
            <span>Phone <em>(optional)</em></span>
            <input type="tel" formControlName="phone" />
            @if (errors()?.fields?.['phone']; as e) { <small class="field__error">{{ e }}</small> }
          </label>
          <label class="field">
            <span>Goal</span>
            <select formControlName="goal">
              @for (goal of goals; track goal) {
                <option [value]="goal">{{ goalLabels[goal] }}</option>
              }
            </select>
          </label>
          <label class="field">
            <span>Start date</span>
            <input type="date" formControlName="start_date" />
            @if (errors()?.fields?.['start_date']; as e) { <small class="field__error">{{ e }}</small> }
          </label>
          @if (isEdit()) {
            <label class="field">
              <span>Status</span>
              <select formControlName="status">
                @for (status of statuses; track status) {
                  <option [value]="status">{{ statusLabels[status] }}</option>
                }
              </select>
            </label>
          }
          <label class="field">
            <span>Weekly check-in day</span>
            <select formControlName="check_in_day">
              <option value="">No weekly check-ins</option>
              @for (day of weekdays; track $index) {
                <option [value]="$index">{{ day }}</option>
              }
            </select>
            <small class="muted">Active clients get a check-in link by email at 8:00 their time.</small>
          </label>
          <label class="field">
            <span>Time zone <em>(leave empty to use yours)</em></span>
            <select formControlName="timezone">
              <option value="">Same as mine</option>
              @for (tz of timeZones; track tz) {
                <option [value]="tz">{{ tz }}</option>
              }
            </select>
          </label>
        </div>

        <label class="field">
          <span>Coach notes <em>(private, never shown to the client)</em></span>
          <textarea formControlName="notes" rows="5"></textarea>
          @if (errors()?.fields?.['notes']; as e) { <small class="field__error">{{ e }}</small> }
        </label>

        <div class="form-actions">
          <button class="btn btn--primary" type="submit" [disabled]="busy()">
            {{ busy() ? 'Saving…' : isEdit() ? 'Save changes' : 'Add client' }}
          </button>
          <a class="btn" [routerLink]="isEdit() ? ['/clients', id()] : ['/clients']">Cancel</a>
        </div>
      </form>
    }
  `,
  styles: `
    .form-card {
      padding: 24px;
      max-width: 760px;
    }
  `,
})
export class ClientForm implements OnInit {
  private readonly clients = inject(ClientsService);
  private readonly router = inject(Router);

  /** From the route on the edit page; undefined on /clients/new. */
  readonly id = input<string>();
  readonly isEdit = computed(() => !!this.id());

  readonly goals = Object.keys(GOAL_LABELS) as ClientGoal[];
  readonly statuses = Object.keys(STATUS_LABELS) as ClientStatus[];
  readonly goalLabels = GOAL_LABELS;
  readonly statusLabels = STATUS_LABELS;
  readonly timeZones = TIME_ZONES;
  readonly weekdays = WEEKDAYS;

  readonly form = inject(NonNullableFormBuilder).group({
    name: ['', [Validators.required, Validators.maxLength(120)]],
    email: ['', [Validators.required, Validators.email]],
    phone: [''],
    goal: ['lose_fat' as ClientGoal, Validators.required],
    start_date: [new Date().toISOString().slice(0, 10)],
    status: ['onboarding' as ClientStatus],
    timezone: [''],
    check_in_day: [''],
    notes: [''],
  });

  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly errors = signal<ApiErrors | null>(null);

  ngOnInit(): void {
    const id = this.id();
    if (!id) return;

    this.loading.set(true);
    this.clients.get(+id).subscribe({
      next: (client) => {
        this.form.setValue({
          name: client.name,
          email: client.email,
          phone: client.phone ?? '',
          goal: client.goal,
          start_date: client.start_date ?? '',
          status: client.status,
          timezone: client.timezone ?? '',
          check_in_day: client.check_in_day === null ? '' : String(client.check_in_day),
          notes: client.notes ?? '',
        });
        this.loading.set(false);
      },
      error: () => this.router.navigate(['/clients']),
    });
  }

  submit(): void {
    if (this.form.invalid) {
      this.errors.set({ message: 'Name, a valid email and a goal are required.', fields: {} });
      return;
    }

    const v = this.form.getRawValue();
    const input: ClientInput = {
      name: v.name,
      email: v.email,
      phone: v.phone || null,
      goal: v.goal,
      start_date: v.start_date || null,
      timezone: v.timezone || null,
      check_in_day: v.check_in_day === '' ? null : +v.check_in_day,
      notes: v.notes || null,
      ...(this.isEdit() ? { status: v.status } : {}),
    };

    this.busy.set(true);
    this.errors.set(null);
    const id = this.id();
    const request = id ? this.clients.update(+id, input) : this.clients.create(input);

    request.subscribe({
      next: (client) => this.router.navigate(['/clients', client.id]),
      error: (err) => {
        this.errors.set(toApiErrors(err));
        this.busy.set(false);
      },
    });
  }
}
