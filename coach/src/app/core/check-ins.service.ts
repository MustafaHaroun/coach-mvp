import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import {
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

  intake(clientId: number): Observable<{ intake: Intake | null; current_target: Target | null }> {
    return this.http
      .get<{ data: { intake: Intake | null; current_target: Target | null } }>(`/api/clients/${clientId}/intake`)
      .pipe(map((r) => r.data));
  }

  sendIntakeLink(clientId: number): Observable<{ url: string; expires_at: string }> {
    return this.http
      .post<{ data: { url: string; expires_at: string } }>(`/api/clients/${clientId}/intake-link`, {})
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

export interface CheckInFormResponse {
  fields: FormField[];
  defaults: FormField[];
  is_default: boolean;
}
