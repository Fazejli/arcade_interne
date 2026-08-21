import { useEffect, useState } from 'react'
import { appelApi } from '../api'
import { useAuth } from '../AuthContext'

const SANS_CYCLE = 'sans_cycle'

export default function Planning() {
  const { aLaPermission } = useAuth()
  const peutGerer = aLaPermission('gerer_planning')

  const [cycles, setCycles] = useState([])
  const [cycleActif, setCycleActif] = useState(null)
  const [nomCycle, setNomCycle] = useState('')
  const [ateliers, setAteliers] = useState([])
  const [nomAtelier, setNomAtelier] = useState('')
  const [erreur, setErreur] = useState(null)

  useEffect(() => {
    chargerCycles()
  }, [])

  useEffect(() => {
    if (cycleActif !== null) chargerAteliers(cycleActif)
  }, [cycleActif])

  function chargerCycles() {
    appelApi('/cycles').then((d) => {
      setCycles(d.cycles)
      if (d.cycles.length > 0 && cycleActif === null) setCycleActif(d.cycles[0].id)
    }).catch((e) => setErreur(e.message))
  }

  function chargerAteliers(cycle) {
    const requete = cycle === SANS_CYCLE ? '/ateliers?sans_cycle=1' : `/ateliers?cycle_id=${cycle}`
    appelApi(requete).then((d) => setAteliers(d.ateliers)).catch((e) => setErreur(e.message))
  }

  async function creerCycle(e) {
    e.preventDefault()
    if (!nomCycle.trim()) return
    const d = await appelApi('/cycles', { method: 'POST', body: { nom: nomCycle } })
    setNomCycle('')
    setCycleActif(d.id)
    chargerCycles()
  }

  async function supprimerCycle(id) {
    if (!confirm('Supprimer ce cycle ? Ses ateliers sont conservés mais détachés.')) return
    await appelApi(`/cycles/${id}`, { method: 'DELETE' })
    if (cycleActif === id) setCycleActif(null)
    chargerCycles()
  }

  async function creerAtelier(e) {
    e.preventDefault()
    if (!nomAtelier.trim() || cycleActif === null || cycleActif === SANS_CYCLE) return
    await appelApi('/ateliers', { method: 'POST', body: { nom: nomAtelier, cycle_id: cycleActif } })
    setNomAtelier('')
    chargerAteliers(cycleActif)
  }

  async function maj(id, champs) {
    await appelApi(`/ateliers/${id}`, { method: 'PATCH', body: champs })
    chargerAteliers(cycleActif)
  }

  async function supprimerAtelier(id) {
    if (!confirm('Supprimer cet atelier du planning ?')) return
    await appelApi(`/ateliers/${id}`, { method: 'DELETE' })
    chargerAteliers(cycleActif)
  }

  return (
    <div className="page-planning">
      <aside className="liste-cycles">
        <h2>Cycles</h2>
        {cycles.map((c) => (
          <div key={c.id} className={`cycle-item ${cycleActif === c.id ? 'actif' : ''}`}>
            <button className="cycle-lien" onClick={() => setCycleActif(c.id)}>
              {c.nom}
            </button>
            {peutGerer && (
              <button className="dossier-supprimer" onClick={() => supprimerCycle(c.id)}>
                ✕
              </button>
            )}
          </div>
        ))}
        <div className={`cycle-item ${cycleActif === SANS_CYCLE ? 'actif' : ''}`}>
          <button className="cycle-lien" onClick={() => setCycleActif(SANS_CYCLE)}>
            Sans cycle
          </button>
        </div>
        {peutGerer && (
          <form onSubmit={creerCycle} className="creation-dossier">
            <input placeholder="Nouveau cycle…" value={nomCycle} onChange={(e) => setNomCycle(e.target.value)} />
            <button type="submit">+</button>
          </form>
        )}
      </aside>

      <div className="contenu-planning">
        <h1>Planning</h1>
        {erreur && <p className="erreur">{erreur}</p>}

        {cycleActif === null ? (
          <p>Crée ou sélectionne un cycle pour voir ses ateliers (généralement une dizaine par cycle).</p>
        ) : (
          <>
            {cycleActif === SANS_CYCLE && (
              <p className="astuce">
                Ateliers pas encore rattachés à un cycle — réassigne-les via la colonne "Cycle" ci-dessous.
              </p>
            )}
            {peutGerer && cycleActif !== SANS_CYCLE && (
              <form onSubmit={creerAtelier} className="ligne-creation">
                <input
                  placeholder="Nom de l'atelier…"
                  value={nomAtelier}
                  onChange={(e) => setNomAtelier(e.target.value)}
                />
                <button type="submit">Ajouter à ce cycle</button>
              </form>
            )}

            <div className="table-scroll">
            <table className="table-liste">
              <thead>
                <tr>
                  <th>Atelier</th>
                  <th>Cycle</th>
                  <th>Statut</th>
                  <th>Date butoir</th>
                  <th>Notes</th>
                  {peutGerer && <th></th>}
                </tr>
              </thead>
              <tbody>
                {ateliers.map((a) => (
                  <tr key={a.id} className={a.en_retard ? 'ligne-en-retard' : ''}>
                    <td>{a.nom}</td>
                    <td>
                      <select
                        value={a.cycle_id || ''}
                        disabled={!peutGerer}
                        onChange={(e) => maj(a.id, { cycle_id: e.target.value ? Number(e.target.value) : null })}
                      >
                        <option value="">Aucun</option>
                        {cycles.map((c) => (
                          <option key={c.id} value={c.id}>
                            {c.nom}
                          </option>
                        ))}
                      </select>
                    </td>
                    <td>
                      <select
                        value={a.statut_planning}
                        disabled={!peutGerer}
                        onChange={(e) => maj(a.id, { statut_planning: e.target.value })}
                      >
                        <option value="a_faire">À faire</option>
                        <option value="en_cours">En cours</option>
                        <option value="en_attente">En attente</option>
                        <option value="termine">Terminé</option>
                      </select>
                    </td>
                    <td>
                      <input
                        type="date"
                        value={a.date_butoir || ''}
                        disabled={!peutGerer}
                        onChange={(e) => maj(a.id, { date_butoir: e.target.value })}
                      />
                      {a.en_retard && <span className="pastille-retard">en retard</span>}
                    </td>
                    <td>
                      <input
                        value={a.notes || ''}
                        disabled={!peutGerer}
                        onChange={(e) => setAteliers(ateliers.map((x) => (x.id === a.id ? { ...x, notes: e.target.value } : x)))}
                        onBlur={(e) => maj(a.id, { notes: e.target.value })}
                      />
                    </td>
                    {peutGerer && (
                      <td>
                        <button onClick={() => supprimerAtelier(a.id)} className="bouton-danger">
                          Supprimer
                        </button>
                      </td>
                    )}
                  </tr>
                ))}
                {ateliers.length === 0 && (
                  <tr>
                    <td colSpan={6}>Aucun atelier ici.</td>
                  </tr>
                )}
              </tbody>
            </table>
            </div>
          </>
        )}
      </div>
    </div>
  )
}
