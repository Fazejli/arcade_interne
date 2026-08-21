const JETON_STOCKAGE = 'outil_interne_jeton'

export function lireJeton() {
  return localStorage.getItem(JETON_STOCKAGE)
}

export function ecrireJeton(jeton) {
  if (jeton) {
    localStorage.setItem(JETON_STOCKAGE, jeton)
  } else {
    localStorage.removeItem(JETON_STOCKAGE)
  }
}

// Enveloppe fetch : ajoute le jeton, sérialise le JSON, et lève une erreur
// lisible sur les réponses non-2xx (le message vient du champ "erreur" de l'API).
export async function appelApi(chemin, options = {}) {
  const entetes = { ...(options.headers || {}) }
  const jeton = lireJeton()
  if (jeton) {
    entetes['Authorization'] = `Bearer ${jeton}`
  }

  let corps = options.body
  if (corps !== undefined && !(corps instanceof FormData)) {
    entetes['Content-Type'] = 'application/json'
    corps = JSON.stringify(corps)
  }

  const reponse = await fetch(`/api${chemin}`, { ...options, headers: entetes, body: corps })
  const texte = await reponse.text()
  const donnees = texte ? JSON.parse(texte) : null

  if (!reponse.ok) {
    throw new Error(donnees?.erreur || `Erreur ${reponse.status}`)
  }

  return donnees
}
