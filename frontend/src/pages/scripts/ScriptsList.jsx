import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { appelApi } from '../../api'
import { useAuth } from '../../AuthContext'

const STATUT_LABEL = {
  brouillon: 'Brouillon',
  en_relecture: 'En relecture',
  valide: 'Validé',
  envoye_monteur: 'Envoyé au monteur',
  monte: 'Monté',
}

export default function ScriptsList() {
  const { aLaPermission } = useAuth()
  const peutEcrire = aLaPermission('ecrire_scripts')
  const navigate = useNavigate()

  const [scripts, setScripts] = useState([])
  const [dossiers, setDossiers] = useState([])
  const [dossierActif, setDossierActif] = useState(null) // null = tout afficher
  const [erreur, setErreur] = useState(null)
  const [titreNouveau, setTitreNouveau] = useState('')
  const [nomNouveauDossier, setNomNouveauDossier] = useState('')
  const [renommage, setRenommage] = useState(null) // { id, valeur }

  useEffect(() => {
    chargerDossiers()
    chargerScripts()
  }, [])

  function chargerDossiers() {
    appelApi('/dossiers').then((d) => setDossiers(d.dossiers)).catch((e) => setErreur(e.message))
  }

  function chargerScripts() {
    appelApi('/scripts').then((d) => setScripts(d.scripts)).catch((e) => setErreur(e.message))
  }

  async function creerScript(e) {
    e.preventDefault()
    if (!titreNouveau.trim()) return
    const d = await appelApi('/scripts', {
      method: 'POST',
      body: { titre: titreNouveau, dossier_id: dossierActif },
    })
    navigate(`/scripts/${d.id}`)
  }

  async function creerDossier(e) {
    e.preventDefault()
    if (!nomNouveauDossier.trim()) return
    await appelApi('/dossiers', { method: 'POST', body: { nom: nomNouveauDossier, parent_id: dossierActif } })
    setNomNouveauDossier('')
    chargerDossiers()
  }

  async function supprimerDossier(id) {
    if (!confirm('Supprimer ce dossier ? Les scripts qu\'il contient remontent à la racine.')) return
    await appelApi(`/dossiers/${id}`, { method: 'DELETE' })
    if (dossierActif === id) setDossierActif(null)
    chargerDossiers()
  }

  async function renommer(id) {
    if (!renommage || !renommage.valeur.trim()) return
    await appelApi(`/scripts/${id}`, { method: 'PATCH', body: { titre: renommage.valeur } })
    setRenommage(null)
    chargerScripts()
  }

  async function deplacer(id, dossierId) {
    await appelApi(`/scripts/${id}`, { method: 'PATCH', body: { dossier_id: dossierId || null } })
    chargerScripts()
  }

  async function supprimerScript(id) {
    if (!confirm('Supprimer définitivement ce script ? Cette action est irréversible.')) return
    await appelApi(`/scripts/${id}`, { method: 'DELETE' })
    chargerScripts()
  }

  async function archiverScript(id) {
    await appelApi(`/scripts/${id}/archiver`, { method: 'POST' })
    chargerScripts()
  }

  function nomsDossiers(liste, prefixe = '') {
    return liste.flatMap((d) => [
      { id: d.id, nom: prefixe + d.nom },
      ...nomsDossiers(d.enfants, prefixe + d.nom + ' / '),
    ])
  }

  function idsDescendants(liste, id) {
    for (const d of liste) {
      if (d.id === id) return [d.id, ...collecterIds(d.enfants)]
      const trouve = idsDescendants(d.enfants, id)
      if (trouve.length) return trouve
    }
    return []
  }

  function collecterIds(liste) {
    return liste.flatMap((d) => [d.id, ...collecterIds(d.enfants)])
  }

  const dossiersAPlat = nomsDossiers(dossiers)
  const idsAutorises = dossierActif === null ? null : idsDescendants(dossiers, dossierActif)
  const scriptsAffiches = idsAutorises === null ? scripts : scripts.filter((s) => idsAutorises.includes(s.dossier_id))

  function ArbreDossiers({ liste, niveau = 0 }) {
    return (
      <>
        {liste.map((d) => (
          <div key={d.id}>
            <div
              className={`dossier-item ${dossierActif === d.id ? 'actif' : ''}`}
              style={{ paddingLeft: `${niveau * 14 + 8}px` }}
            >
              <button className="dossier-lien" onClick={() => setDossierActif(d.id)}>
                📁 {d.nom}
              </button>
              {peutEcrire && (
                <button className="dossier-supprimer" onClick={() => supprimerDossier(d.id)}>
                  ✕
                </button>
              )}
            </div>
            <ArbreDossiers liste={d.enfants} niveau={niveau + 1} />
          </div>
        ))}
      </>
    )
  }

  return (
    <div className="page-espace-travail">
      <aside className="arbre-dossiers">
        <button className={dossierActif === null ? 'actif' : ''} onClick={() => setDossierActif(null)}>
          📄 Tout
        </button>
        <ArbreDossiers liste={dossiers} />
        {peutEcrire && (
          <form onSubmit={creerDossier} className="creation-dossier">
            <input
              placeholder="Nouveau dossier…"
              value={nomNouveauDossier}
              onChange={(e) => setNomNouveauDossier(e.target.value)}
            />
            <button type="submit">+</button>
          </form>
        )}
      </aside>

      <div className="liste-espace-travail">
        <h1>Espace de travail</h1>
        {erreur && <p className="erreur">{erreur}</p>}

        {peutEcrire && (
          <form onSubmit={creerScript} className="ligne-creation">
            <input
              placeholder="Titre du nouvel espace…"
              value={titreNouveau}
              onChange={(e) => setTitreNouveau(e.target.value)}
            />
            <button type="submit">Créer{dossierActif !== null ? ' ici' : ''}</button>
          </form>
        )}

        <div className="table-scroll">
        <table className="table-liste">
          <thead>
            <tr>
              <th>Titre</th>
              <th>Statut</th>
              <th>Dossier</th>
              <th>Dernière modification</th>
              {peutEcrire && <th>Actions</th>}
            </tr>
          </thead>
          <tbody>
            {scriptsAffiches.map((s) => (
              <tr key={s.id}>
                <td>
                  {renommage?.id === s.id ? (
                    <input
                      autoFocus
                      value={renommage.valeur}
                      onChange={(e) => setRenommage({ id: s.id, valeur: e.target.value })}
                      onBlur={() => renommer(s.id)}
                      onKeyDown={(e) => e.key === 'Enter' && renommer(s.id)}
                    />
                  ) : (
                    <Link to={`/scripts/${s.id}`}>{s.titre}</Link>
                  )}
                </td>
                <td>
                  <span className={`pastille statut-${s.statut}`}>{STATUT_LABEL[s.statut] || s.statut}</span>
                </td>
                <td>
                  {peutEcrire ? (
                    <select value={s.dossier_id || ''} onChange={(e) => deplacer(s.id, e.target.value ? Number(e.target.value) : null)}>
                      <option value="">Racine</option>
                      {dossiersAPlat.map((d) => (
                        <option key={d.id} value={d.id}>
                          {d.nom}
                        </option>
                      ))}
                    </select>
                  ) : (
                    dossiersAPlat.find((d) => d.id === s.dossier_id)?.nom || 'Racine'
                  )}
                </td>
                <td>{s.maj_le}</td>
                {peutEcrire && (
                  <td className="actions-ligne">
                    <button onClick={() => setRenommage({ id: s.id, valeur: s.titre })}>Renommer</button>
                    <button onClick={() => archiverScript(s.id)}>Archiver</button>
                    <button onClick={() => supprimerScript(s.id)} className="bouton-danger">
                      Supprimer
                    </button>
                  </td>
                )}
              </tr>
            ))}
            {scriptsAffiches.length === 0 && (
              <tr>
                <td colSpan={peutEcrire ? 5 : 4}>Aucun espace de travail ici.</td>
              </tr>
            )}
          </tbody>
        </table>
        </div>
      </div>
    </div>
  )
}
