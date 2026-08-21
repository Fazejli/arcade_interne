import { useState } from 'react'
import { appelApi } from '../api'
import { useAuth } from '../AuthContext'

export default function Settings() {
  const { utilisateur } = useAuth()
  const [ancien, setAncien] = useState('')
  const [nouveau, setNouveau] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [erreur, setErreur] = useState(null)
  const [info, setInfo] = useState(null)

  async function changerMotDePasse(e) {
    e.preventDefault()
    setErreur(null)
    setInfo(null)

    if (nouveau !== confirmation) {
      setErreur('Les deux mots de passe ne correspondent pas.')
      return
    }

    try {
      await appelApi('/auth/mot-de-passe', {
        method: 'PATCH',
        body: { ancien_mot_de_passe: ancien, nouveau_mot_de_passe: nouveau },
      })
      setInfo('Mot de passe changé.')
      setAncien('')
      setNouveau('')
      setConfirmation('')
    } catch (err) {
      setErreur(err.message)
    }
  }

  return (
    <div>
      <h1>Réglages</h1>

      <section>
        <h2>Profil</h2>
        <p>
          <strong>{utilisateur.nom_affiche}</strong> — {utilisateur.email}
        </p>
        <p>{utilisateur.est_root ? 'Compte root' : 'Compte standard'}</p>
      </section>

      <section>
        <h2>Changer de mot de passe</h2>
        {erreur && <p className="erreur">{erreur}</p>}
        {info && <p className="info">{info}</p>}
        <form onSubmit={changerMotDePasse} className="formulaire-reglages">
          <label>
            Mot de passe actuel
            <input type="password" value={ancien} onChange={(e) => setAncien(e.target.value)} required />
          </label>
          <label>
            Nouveau mot de passe
            <input
              type="password"
              value={nouveau}
              onChange={(e) => setNouveau(e.target.value)}
              minLength={8}
              required
            />
          </label>
          <label>
            Confirmer le nouveau mot de passe
            <input
              type="password"
              value={confirmation}
              onChange={(e) => setConfirmation(e.target.value)}
              minLength={8}
              required
            />
          </label>
          <button type="submit">Changer le mot de passe</button>
        </form>
        {utilisateur.est_root && (
          <p className="astuce">
            Pour réinitialiser le mot de passe d'un autre compte, utilise la page « Comptes ».
          </p>
        )}
      </section>
    </div>
  )
}
