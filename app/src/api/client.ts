export class ApiError extends Error {
  /** status 0 : serveur injoignable (pas de réseau, ou serveur arrêté). */
  constructor(public status: number, message: string) {
    super(message)
  }
}

export const OFFLINE_MESSAGE =
  'Hors connexion : vos données sont enregistrées et seront envoyées au retour du réseau.'

async function errorFrom(res: Response): Promise<ApiError> {
  if (res.status >= 500) return new ApiError(res.status, 'Le serveur rencontre un problème. Réessayez plus tard.')
  const body = (await res.json().catch(() => null)) as { error?: string } | null
  return new ApiError(res.status, body?.error ?? `La demande a échoué (erreur ${res.status}).`)
}

/** Appel JSON vers l'API. Le cookie de session (HttpOnly) est envoyé automatiquement. Erreurs en français. */
export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const res = await send(path, init)
  return (res.status === 204 ? undefined : await res.json()) as T
}

/** La réponse brute (un fichier, par exemple), avec les mêmes erreurs. */
export async function send(path: string, init: RequestInit = {}): Promise<Response> {
  let res: Response
  try {
    res = await fetch(`/api${path}`, {
      credentials: 'same-origin',
      ...init,
      headers: { 'Content-Type': 'application/json', ...init.headers },
    })
  } catch {
    throw new ApiError(0, 'Serveur injoignable. Vérifiez votre connexion puis réessayez.')
  }
  if (!res.ok) throw await errorFrom(res)
  return res
}
