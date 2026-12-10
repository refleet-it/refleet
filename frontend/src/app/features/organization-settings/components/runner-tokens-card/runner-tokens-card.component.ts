import { Component, inject, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmCardImports } from '@spartan-ng/helm/card';
import { HlmDialogService } from '@spartan-ng/helm/dialog';
import { HlmFieldImports } from '@spartan-ng/helm/field';
import { HlmInput } from '@spartan-ng/helm/input';
import { HlmLabel } from '@spartan-ng/helm/label';
import { ApiKey, CreatedApiKey } from '../../../../core/models/api-key.model';
import { RunnerTokenService } from '../../../../core/services/runner-token.service';
import { formatDateTime } from '../../../../shared/utils/format-date';
import {
  ConfirmDialogComponent,
  ConfirmDialogContext,
} from '../../../../shared/modals/confirm-dialog/confirm-dialog.component';

@Component({
  selector: 'app-runner-tokens-card',
  standalone: true,
  imports: [FormsModule, HlmButton, HlmCardImports, HlmFieldImports, HlmInput, HlmLabel],
  templateUrl: './runner-tokens-card.component.html',
})
export class RunnerTokensCardComponent implements OnInit {
  private readonly runnerTokenService = inject(RunnerTokenService);
  private readonly dialogService = inject(HlmDialogService);

  protected readonly tokens = signal<ApiKey[]>([]);
  protected readonly isLoading = signal(true);
  protected readonly newTokenName = signal('');
  protected readonly isCreating = signal(false);
  protected readonly createdToken = signal<CreatedApiKey | null>(null);
  protected readonly copied = signal(false);
  protected readonly revokingId = signal<string | null>(null);

  protected readonly formatDate = formatDateTime;

  ngOnInit(): void {
    this.load();
  }

  create(): void {
    const name = this.newTokenName().trim();
    if (!name || this.isCreating()) {
      return;
    }

    this.isCreating.set(true);
    this.runnerTokenService.create(name).subscribe({
      next: created => {
        this.isCreating.set(false);
        this.newTokenName.set('');
        this.createdToken.set(created);
        this.load();
      },
      error: () => this.isCreating.set(false),
    });
  }

  copy(token: string): void {
    void navigator.clipboard.writeText(token);
    this.copied.set(true);
    setTimeout(() => this.copied.set(false), 2000);
  }

  dismissCreated(): void {
    this.createdToken.set(null);
  }

  revoke(token: ApiKey): void {
    this.dialogService
      .open<boolean, ConfirmDialogContext>(ConfirmDialogComponent, {
        context: {
          title: `Revoke ${token.name}?`,
          description:
            'Every runner using this token stops at its next request. This cannot be undone.',
          confirmLabel: 'Revoke',
          destructive: true,
        },
      })
      .closed$.subscribe(confirmed => {
        if (!confirmed) {
          return;
        }

        this.revokingId.set(token.id);
        this.runnerTokenService.revoke(token.id).subscribe({
          next: () => {
            this.revokingId.set(null);
            this.load();
          },
          error: () => this.revokingId.set(null),
        });
      });
  }

  private load(): void {
    this.isLoading.set(true);
    this.runnerTokenService.list().subscribe({
      next: result => {
        this.tokens.set(result.runnerTokens);
        this.isLoading.set(false);
      },
      error: () => this.isLoading.set(false),
    });
  }
}
