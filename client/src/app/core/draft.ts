/**
 * Saves form progress on the phone so nothing is lost if the page is closed
 * or the connection drops. Cleared after a successful submit. Storage can be
 * unavailable (private mode), so every call is wrapped.
 */
export function loadDraft<T>(key: string): Partial<T> | null {
  try {
    const raw = localStorage.getItem(key);
    return raw ? (JSON.parse(raw) as Partial<T>) : null;
  } catch {
    return null;
  }
}

export function saveDraft(key: string, value: unknown): void {
  try {
    localStorage.setItem(key, JSON.stringify(value));
  } catch {
    // Storage full or blocked: the form still works, it just isn't saved.
  }
}

export function clearDraft(key: string): void {
  try {
    localStorage.removeItem(key);
  } catch {
    // ignore
  }
}

/** Drafts are keyed by a prefix of the token, so different links never share a draft. */
export function draftKey(kind: string, token: string): string {
  return `draft:${kind}:${token.slice(0, 16)}`;
}
