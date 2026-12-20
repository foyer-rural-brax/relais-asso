export class ApiError extends Error {
  constructor(public status: number, message: string) {
    super(message)
  }
}

/** Appel JSON vers l'API. Le cookie de session (HttpOnly) est envoyé automatiquement. */
export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const res = await fetch(`/api${path}`, {
    credentials: 'same-origin',
    ...init,
    headers: { 'Content-Type': 'application/json', ...init.headers },
  })
  if (!res.ok) throw new ApiError(res.status, await res.text())
  return (res.status === 204 ? undefined : await res.json()) as T
}
