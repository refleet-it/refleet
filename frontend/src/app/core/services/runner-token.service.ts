import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { ApiKey, CreatedApiKey } from '../models/api-key.model';

interface ListRunnerTokensResponse {
  runnerTokens: ApiKey[];
  count: number;
}

@Injectable({
  providedIn: 'root',
})
export class RunnerTokenService {
  private readonly http = inject(HttpClient);

  list(): Observable<ListRunnerTokensResponse> {
    return this.http.get<ListRunnerTokensResponse>(`${environment.apiUrl}/identity/runner-tokens`);
  }

  create(name: string): Observable<CreatedApiKey> {
    return this.http.post<CreatedApiKey>(`${environment.apiUrl}/identity/runner-tokens`, { name });
  }

  revoke(runnerTokenId: string): Observable<void> {
    return this.http.delete<void>(`${environment.apiUrl}/identity/runner-tokens/${runnerTokenId}`);
  }
}
