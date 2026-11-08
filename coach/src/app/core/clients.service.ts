import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { Client, ClientInput, Paginated } from './models';

@Injectable({ providedIn: 'root' })
export class ClientsService {
  private readonly http = inject(HttpClient);

  list(options: { archived: boolean; search: string; page: number }): Observable<Paginated<Client>> {
    let params = new HttpParams().set('page', options.page);
    if (options.archived) params = params.set('archived', 1);
    if (options.search.trim()) params = params.set('search', options.search.trim());
    return this.http.get<Paginated<Client>>('/api/clients', { params });
  }

  get(id: number): Observable<Client> {
    return this.http.get<{ data: Client }>(`/api/clients/${id}`).pipe(map((r) => r.data));
  }

  create(input: ClientInput): Observable<Client> {
    return this.http.post<{ data: Client }>('/api/clients', input).pipe(map((r) => r.data));
  }

  update(id: number, input: ClientInput): Observable<Client> {
    return this.http.put<{ data: Client }>(`/api/clients/${id}`, input).pipe(map((r) => r.data));
  }

  archive(id: number): Observable<Client> {
    return this.http.post<{ data: Client }>(`/api/clients/${id}/archive`, {}).pipe(map((r) => r.data));
  }

  unarchive(id: number): Observable<Client> {
    return this.http
      .post<{ data: Client }>(`/api/clients/${id}/unarchive`, {})
      .pipe(map((r) => r.data));
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(`/api/clients/${id}`);
  }
}
