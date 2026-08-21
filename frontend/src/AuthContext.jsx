import { createContext, useContext, useEffect, useState } from 'react'
import { appelApi, ecrireJeton, lireJeton } from './api'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [utilisateur, setUtilisateur] = useState(null)
  const [chargement, setChargement] = useState(true)

  useEffect(() => {
    if (!lireJeton()) {
      setChargement(false)
      return
    }
    appelApi('/auth/me')
      .then((d) => setUtilisateur(d.utilisateur))
      .catch(() => ecrireJeton(null))
      .finally(() => setChargement(false))
  }, [])

  async function connexion(email, motDePasse) {
    const d = await appelApi('/auth/login', {
      method: 'POST',
      body: { email, mot_de_passe: motDePasse },
    })
    ecrireJeton(d.jeton)
    setUtilisateur(d.utilisateur)
  }

  async function deconnexion() {
    try {
      await appelApi('/auth/logout', { method: 'POST' })
    } finally {
      ecrireJeton(null)
      setUtilisateur(null)
    }
  }

  function aLaPermission(cle) {
    if (!utilisateur) return false
    if (utilisateur.est_root) return true
    return (utilisateur.permissions || []).includes(cle)
  }

  return (
    <AuthContext.Provider value={{ utilisateur, chargement, connexion, deconnexion, aLaPermission }}>
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth() {
  return useContext(AuthContext)
}
