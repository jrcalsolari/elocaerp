export type SyncPushPhase = 'idle' | 'syncing' | 'failed';

export function syncPushPhaseLabel(phase: SyncPushPhase): string {
  switch (phase) {
    case 'syncing':
      return 'Enviando fila…';
    case 'failed':
      return 'Falha no envio — toque para tentar de novo';
    default:
      return '';
  }
}
