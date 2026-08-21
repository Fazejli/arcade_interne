import { useEffect, useState } from 'react'
import { appelApi } from '../api'

const PERMISSIONS = [
  ['ecrire_scripts', 'Écrire les scripts'],
  ['commenter', 'Commenter'],
  ['editer_charte', 'Éditer la charte'],
  ['gerer_planning', 'Gérer le planning'],
  ['editer_lien_frameio', 'Éditer le lien Frame.io'],
  ['deposer_video', 'Déposer une vidéo'],
  ['consulter_blocs', 'Consulter les blocs'],
  ['envoyer_message', 'Envoyer des messages'],
]

export default function Comptes() {
  const [comptes, setComptes] = useState([])
  const [erreur, setErreur] = useState(null)
  const [nouveau, setNouveau] = useState({ email: '', mot_de_passe: '', nom_affiche: '', modele: 'user' })
  const [compteOuvert, setCompteOuvert] = useState(null)
  const [activite, setActivite] = useState(null)

  useEffect(() => {
    charger()
  }, [])

  function charger() {
    appelApi('/comptes').then((d) => setComptes(d.comptes)).catch((e) => setErreur(e.message))
  }

  async function creer(e) {
    e.preventDefault()
    setErreur(null)
    try {
      await appelApi('/comptes', { method: 'POST', body: nouveau })
      setNouveau({ email: '', mot_de_passe: '', nom_affiche: '', modele: 'user' })
      charger()
    } catch (err) {
      setErreur(err.message)
    }
  }

  async function togglePermission(compte, cle) {
    const permissions = { ...compte.permissions, [cle]: !compte.permissions[cle] }
    await appelApi(`/comptes/${compte.id}`, { method: 'PATCH', body: { permissions } })
    charger()
  }

  async function toggleActif(compte) {
    await appelApi(`/comptes/${compte.id}`, { method: 'PATCH', body: { actif: !compte.actif } })
    charger()
  }

  async function afficherActivite(compte) {
    if (compteOuvert === compte.id) {
      setCompteOuvert(null)
      setActivite(null)
      return
    }
    setCompteOuvert(compte.id)
    const d = await appelApi(`/comptes/${compte.id}/activite`)
    setActivite(d)
  }

  async function supprimer(compte) {
    if (!confirm(`Supprimer définitivement le compte "${compte.nom_affiche}" ?`)) return
    setErreur(null)
    try {
      await appelApi(`/comptes/${compte.id}`, { method: 'DELETE' })
      charger()
    } catch (err) {
      setErreur(err.message)
    }
  }

  return (
    <div>
      <h1>Comptes</h1>
      {erreur && <p className="erreur">{erreur}</p>}

      <form onSubmit={creer} className="formulaire-compte">
        <input placeholder="Email" type="email" value={nouveau.email} onChange={(e) => setNouveau({ ...nouveau, email: e.target.value })} required />
        <input placeholder="Mot de passe" type="password" value={nouveau.mot_de_passe} onChange={(e) => setNouveau({ ...nouveau, mot_de_passe: e.target.value })} required />
        <input placeholder="Nom affiché" value={nouveau.nom_affiche} onChange={(e) => setNouveau({ ...nouveau, nom_affiche: e.target.value })} required />
        <select value={nouveau.modele} onChange={(e) => setNouveau({ ...nouveau, modele: e.target.value })}>
          <option value="user">Modèle "user"</option>
          <option value="monteur">Modèle "monteur"</option>
        </select>
        <button type="submit">Créer (max 5 comptes)</button>
      </form>

      {comptes.map((c) => (
        <div key={c.id} className="carte-compte">
          <h3 className="titre-compte-cliquable" onClick={() => afficherActivite(c)}>
            {c.nom_affiche} — {c.email} {c.est_root && <span className="pastille">root</span>}
          </h3>

          {compteOuvert === c.id && (
            <div className="panneau-activite">
              {!activite ? (
                <p className="chargement">Chargement…</p>
              ) : (
                <>
                  <p>
                    <strong>{activite.scripts.length}</strong> script(s) créé(s),{' '}
                    <strong>{activite.commentaires.length}</strong> commentaire(s),{' '}
                    <strong>{activite.videos.length}</strong> vidéo(s) déposée(s),{' '}
                    <strong>{activite.messages.length}</strong> message(s)
                  </p>
                  {activite.scripts.length > 0 && (
                    <>
                      <h4>Scripts créés</h4>
                      <ul>
                        {activite.scripts.map((s) => (
                          <li key={`s-${s.id}`}>
                            {s.titre} — {s.statut} — {s.cree_le}
                          </li>
                        ))}
                      </ul>
                    </>
                  )}
                  {activite.commentaires.length > 0 && (
                    <>
                      <h4>Commentaires</h4>
                      <ul>
                        {activite.commentaires.map((com) => (
                          <li key={`c-${com.id}`}>
                            "{com.contenu.slice(0, 80)}" — {com.cree_le}
                          </li>
                        ))}
                      </ul>
                    </>
                  )}
                  {activite.videos.length > 0 && (
                    <>
                      <h4>Vidéos déposées</h4>
                      <ul>
                        {activite.videos.map((v) => (
                          <li key={`v-${v.id}`}>
                            {v.nom_fichier} — {v.statut_transfert} — {v.depose_le}
                          </li>
                        ))}
                      </ul>
                    </>
                  )}
                  {activite.messages.length > 0 && (
                    <>
                      <h4>Messages</h4>
                      <ul>
                        {activite.messages.map((m) => (
                          <li key={`m-${m.id}`}>
                            {m.sujet} — {m.expediteur_id === c.id ? 'envoyé' : 'reçu'} — {m.cree_le}
                          </li>
                        ))}
                      </ul>
                    </>
                  )}
                  {activite.scripts.length === 0 &&
                    activite.commentaires.length === 0 &&
                    activite.videos.length === 0 &&
                    activite.messages.length === 0 && <p>Aucune activité pour l'instant.</p>}
                </>
              )}
            </div>
          )}
          {!c.est_root && (
            <>
              <label className="case-actif">
                <input type="checkbox" checked={c.actif} onChange={() => toggleActif(c)} /> Compte actif
              </label>
              <div className="grille-permissions">
                {PERMISSIONS.map(([cle, label]) => (
                  <label key={cle}>
                    <input
                      type="checkbox"
                      checked={!!c.permissions?.[cle]}
                      onChange={() => togglePermission(c, cle)}
                    />
                    {label}
                  </label>
                ))}
              </div>
              <button onClick={() => supprimer(c)} className="bouton-danger">
                Supprimer le compte
              </button>
            </>
          )}
        </div>
      ))}
    </div>
  )
}
