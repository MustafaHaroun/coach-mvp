import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import {
  BillingOverview,
  Macros,
  MessageTemplate,
  Report,
  ScheduledMessage,
  TargetsOverview,
  AttentionReason,
  AttentionRow,
  MacroValues,
  NutritionSummary,
  CheckIn,
  CheckInSchedule,
  FormField,
  CoachingSettings,
  DeletionRequestItem,
  Intake,
  Paginated,
  Target,
  WeightPoint,
} from './models';

export interface CheckInDetailResponse {
  data: CheckIn;
  weight_history: WeightPoint[];
  compare_with: CheckIn[];
  /** Nutrition logged in the 7 days up to the check-in day. */
  nutrition: ({ source: 'days' | 'weekly_average'; days_logged: number } & MacroValues) | null;
  target: Target | null;
}

@Injectable({ providedIn: 'root' })
export class CheckInsService {
  private readonly http = inject(HttpClient);

  inbox(status: 'submitted' | 'reviewed', page = 1): Observable<Paginated<CheckIn>> {
    const params = new HttpParams().set('status', status).set('page', page);
    return this.http.get<Paginated<CheckIn>>('/api/check-ins', { params });
  }

  get(id: number): Observable<CheckInDetailResponse> {
    return this.http.get<CheckInDetailResponse>(`/api/check-ins/${id}`);
  }

  review(id: number, reply: string): Observable<CheckIn> {
    return this.http
      .post<{ data: CheckIn }>(`/api/check-ins/${id}/review`, { reply })
      .pipe(map((r) => r.data));
  }

  resend(id: number): Observable<{ url: string }> {
    return this.http.post<{ data: { url: string } }>(`/api/check-ins/${id}/resend`, {}).pipe(map((r) => r.data));
  }

  forClient(clientId: number): Observable<{ data: CheckIn[]; weight_history: WeightPoint[]; schedule: CheckInSchedule }> {
    return this.http.get<{ data: CheckIn[]; weight_history: WeightPoint[]; schedule: CheckInSchedule }>(
      `/api/clients/${clientId}/check-ins`,
    );
  }

  /** Sends this week's check-in now, ahead of the weekly schedule. */
  sendNow(clientId: number): Observable<{ data: CheckIn; schedule: CheckInSchedule }> {
    return this.http.post<{ data: CheckIn; schedule: CheckInSchedule }>(`/api/clients/${clientId}/check-ins`, {});
  }

  intake(clientId: number): Observable<{ requested_at: string | null; intake: Intake | null; current_target: Target | null }> {
    return this.http
      .get<{ data: { requested_at: string | null; intake: Intake | null; current_target: Target | null } }>(
        `/api/clients/${clientId}/intake`,
      )
      .pipe(map((r) => r.data));
  }

  /** Puts the intake on the client's to-do list and emails them their page link. */
  sendIntakeLink(clientId: number): Observable<{ url: string; intake_requested_at: string }> {
    return this.http
      .post<{ data: { url: string; intake_requested_at: string } }>(`/api/clients/${clientId}/intake-link`, {})
      .pipe(map((r) => r.data));
  }

  attention(): Observable<AttentionRow[]> {
    return this.http.get<{ data: AttentionRow[] }>('/api/attention').pipe(map((r) => r.data));
  }

  markHandled(clientId: number, reason: AttentionReason): Observable<void> {
    return this.http.post<void>(`/api/attention/${clientId}/handled`, { reason });
  }

  nutrition(clientId: number): Observable<NutritionSummary> {
    return this.http.get<{ data: NutritionSummary }>(`/api/clients/${clientId}/nutrition`).pipe(map((r) => r.data));
  }

  // --- Targets and suggestions ---

  targets(clientId: number): Observable<TargetsOverview> {
    return this.http.get<{ data: TargetsOverview }>(`/api/clients/${clientId}/targets`).pipe(map((r) => r.data));
  }

  setTargets(clientId: number, body: Macros & { note: string | null }): Observable<Target> {
    return this.http.post<{ data: Target }>(`/api/clients/${clientId}/targets`, body).pipe(map((r) => r.data));
  }

  approveSuggestion(id: number, body?: Macros & { note: string | null }): Observable<Target> {
    return this.http.post<{ data: Target }>(`/api/suggestions/${id}/approve`, body ?? {}).pipe(map((r) => r.data));
  }

  dismissSuggestion(id: number): Observable<unknown> {
    return this.http.post(`/api/suggestions/${id}/dismiss`, {});
  }

  // --- Reports ---

  reports(clientId: number): Observable<Report[]> {
    return this.http.get<{ data: Report[] }>(`/api/clients/${clientId}/reports`).pipe(map((r) => r.data));
  }

  createReport(clientId: number, body: { period: string; from?: string; to?: string; summary: string | null }): Observable<Report> {
    return this.http.post<{ data: Report }>(`/api/clients/${clientId}/reports`, body).pipe(map((r) => r.data));
  }

  report(id: number): Observable<Report> {
    return this.http.get<{ data: Report }>(`/api/reports/${id}`).pipe(map((r) => r.data));
  }

  reportDownloadUrl(id: number): Observable<string> {
    return this.http.get<{ data: { url: string } }>(`/api/reports/${id}/download`).pipe(map((r) => r.data.url));
  }

  shareReport(id: number, share: boolean): Observable<Report> {
    return this.http.post<{ data: Report }>(`/api/reports/${id}/${share ? 'share' : 'unshare'}`, {}).pipe(map((r) => r.data));
  }

  deleteReport(id: number): Observable<void> {
    return this.http.delete<void>(`/api/reports/${id}`);
  }

  // --- Messages ---

  templates(): Observable<MessageTemplate[]> {
    return this.http.get<{ data: MessageTemplate[] }>('/api/message-templates').pipe(map((r) => r.data));
  }

  saveTemplate(t: { id?: number; name: string; body: string }): Observable<MessageTemplate> {
    const req = t.id
      ? this.http.put<{ data: MessageTemplate }>(`/api/message-templates/${t.id}`, t)
      : this.http.post<{ data: MessageTemplate }>('/api/message-templates', t);
    return req.pipe(map((r) => r.data));
  }

  deleteTemplate(id: number): Observable<void> {
    return this.http.delete<void>(`/api/message-templates/${id}`);
  }

  scheduledMessages(): Observable<ScheduledMessage[]> {
    return this.http.get<{ data: ScheduledMessage[] }>('/api/scheduled-messages').pipe(map((r) => r.data));
  }

  scheduleMessage(body: { subject: string; body: string; send_at: string; client_ids: number[] }): Observable<ScheduledMessage> {
    return this.http.post<{ data: ScheduledMessage }>('/api/scheduled-messages', body).pipe(map((r) => r.data));
  }

  cancelMessage(id: number): Observable<ScheduledMessage> {
    return this.http.post<{ data: ScheduledMessage }>(`/api/scheduled-messages/${id}/cancel`, {}).pipe(map((r) => r.data));
  }

  // --- Billing ---

  billing(): Observable<BillingOverview> {
    return this.http.get<{ data: BillingOverview }>('/api/billing').pipe(map((r) => r.data));
  }

  checkout(interval: 'month' | 'year'): Observable<string> {
    return this.http.post<{ data: { url: string } }>('/api/billing/checkout', { interval }).pipe(map((r) => r.data.url));
  }

  portal(): Observable<string> {
    return this.http.post<{ data: { url: string } }>('/api/billing/portal', {}).pipe(map((r) => r.data.url));
  }

  clientPage(clientId: number): Observable<ClientPageStatus> {
    return this.http.get<{ data: ClientPageStatus }>(`/api/clients/${clientId}/page`).pipe(map((r) => r.data));
  }

  /** A fresh link to the client's page (earlier links keep working), optionally emailed to them. */
  clientPageLink(clientId: number, sendEmail: boolean): Observable<ClientPageStatus & { url: string }> {
    return this.http
      .post<{ data: ClientPageStatus & { url: string } }>(`/api/clients/${clientId}/page-link`, { send_email: sendEmail })
      .pipe(map((r) => r.data));
  }

  revokeClientLinks(clientId: number): Observable<ClientPageStatus> {
    return this.http
      .post<{ data: ClientPageStatus }>(`/api/clients/${clientId}/revoke-links`, {})
      .pipe(map((r) => r.data));
  }

  approveIntake(
    clientId: number,
    intakeId: number,
    body: { calories: number; protein_g: number; carbs_g: number; fat_g: number; note: string | null },
  ): Observable<Target> {
    return this.http
      .post<{ data: Target }>(`/api/clients/${clientId}/intake/${intakeId}/approve`, body)
      .pipe(map((r) => r.data));
  }

  deletionRequests(): Observable<DeletionRequestItem[]> {
    return this.http.get<{ data: DeletionRequestItem[] }>('/api/deletion-requests').pipe(map((r) => r.data));
  }

  dismissDeletionRequest(id: number): Observable<void> {
    return this.http.post<void>(`/api/deletion-requests/${id}/dismiss`, {});
  }

  coachingSettings(): Observable<CoachingSettings> {
    return this.http.get<{ data: CoachingSettings }>('/api/settings/coaching').pipe(map((r) => r.data));
  }

  saveCoachingSettings(settings: CoachingSettings): Observable<CoachingSettings> {
    return this.http
      .put<{ data: CoachingSettings }>('/api/settings/coaching', settings)
      .pipe(map((r) => r.data));
  }

  checkInForm(): Observable<CheckInFormResponse> {
    return this.http.get<{ data: CheckInFormResponse }>('/api/settings/check-in-form').pipe(map((r) => r.data));
  }

  saveCheckInForm(fields: FormField[]): Observable<CheckInFormResponse> {
    return this.http
      .put<{ data: CheckInFormResponse }>('/api/settings/check-in-form', { fields })
      .pipe(map((r) => r.data));
  }
}

export interface ClientPageStatus {
  active_links: number;
  last_opened_at: string | null;
  confirmed_devices: number;
}

export interface CheckInFormResponse {
  fields: FormField[];
  defaults: FormField[];
  is_default: boolean;
}
