import { useEffect, useState } from 'react'
import { appelApi } from '../api'
import { useAuth } from '../AuthContext'

export default function Blocs() {
  const { utilisateur } = useAuth()
  const estRoot = utilisateur.est_root

  const [types, setTypes] = useState([])
  const [blocs, setBlocs] = useState([])
  const [catalogues, setCatalogues] = useState([])
  const [catalogueActif, setCatalogueActif] = useState(null)
  const [entrees, setEntrees] = useState([])
  const [erreur, setErreur] = useState(null)

  const [nouveauBloc, setNouveauBloc] = useState({ type_bloc_id: '', texte_exact: '', description: '' })
  const [nomCatalogue, setNomCatalogue] = useState('')
  const [nouvelleEntree, setNouvelleEntree] = useState({ texte_exact: '', description: '' })

  useEffect(() => {
    appelApi('/types-bloc').then((d) => setTypes(d.types_bloc)).catch((e) => setErreur(e.message))
    appelApi('/blocs').then((d) => setBlocs(d.blocs)).catch((e) => setErreur(e.message))
    appelApi('/catalogues').then((d) => setCatalogues(d.catalogues)).catch((e) => setErreur(e.message))
  }, [])

  useEffect(() => {
    if (catalogueActif) {
      appelApi(`/catalogues/${catalogueActif}/entrees`).then((d) => setEntrees(d.entrees))
    }
  }, [catalogueActif])

  async function creerBloc(e) {
    e.preventDefault()
    await appelApi('/blocs', { method: 'POST', body: nouveauBloc })
    setNouveauBloc({ type_bloc_id: '', texte_exact: '', description: '' })
    appelApi('/blocs').then((d) => setBlocs(d.blocs))
  }

  async function creerCatalogue(e) {
    e.preventDefault()
    if (!nomCatalogue.trim()) return
    await appelApi('/catalogues', { method: 'POST', body: { nom: nomCatalogue } })
    setNomCatalogue('')
    appelApi('/catalogues').then((d) => setCatalogues(d.catalogues))
  }

  async function creerEntree(e) {
    e.preventDefault()
    await appelApi(`/catalogues/${catalogueActif}/entrees`, { method: 'POST', body: nouvelleEntree })
    setNouvelleEntree({ texte_exact: '', description: '' })
    appelApi(`/catalogues/${catalogueActif}/entrees`).then((d) => setEntrees(d.entrees))
  }

  return (
    <div>
      <h1>Blocs &amp; catalogues</h1>
      {erreur && <p className="erreur">{erreur}</p>}

      <section>
        <h2>Catalogue de blocs Scratch</h2>
        <div className="pastilles-types">
          {types.map((t) => (
            <span key={t.id} className="pastille" style={{ background: t.couleur_hex }}>
              {t.nom}
            </span>
          ))}
        </div>

        {estRoot && (
          <form onSubmit={creerBloc} className="ligne-creation">
            <select
              value={nouveauBloc.type_bloc_id}
              onChange={(e) => setNouveauBloc({ ...nouveauBloc, type_bloc_id: e.target.value })}
              required
            >
              <option value="">Famille…</option>
              {types.map((t) => (
                <option key={t.id} value={t.id}>
                  {t.nom}
                </option>
              ))}
            </select>
            <input
              placeholder="Texte exact (ex. quand [drapeau vert] est cliqué)"
              value={nouveauBloc.texte_exact}
              onChange={(e) => setNouveauBloc({ ...nouveauBloc, texte_exact: e.target.value })}
              required
            />
            <input
              placeholder="Description"
              value={nouveauBloc.description}
              onChange={(e) => setNouveauBloc({ ...nouveauBloc, description: e.target.value })}
            />
            <button type="submit">Ajouter</button>
          </form>
        )}

        <div className="table-scroll">
        <table className="table-liste">
          <thead>
            <tr>
              <th>Famille</th>
              <th>Texte exact</th>
              <th>Description</th>
            </tr>
          </thead>
          <tbody>
            {blocs.map((b) => (
              <tr key={b.id}>
                <td>
                  <span className="pastille" style={{ background: b.couleur_hex }}>
                    {b.type_nom}
                  </span>
                </td>
                <td>{b.texte_exact}</td>
                <td>{b.description}</td>
              </tr>
            ))}
          </tbody>
        </table>
        </div>
      </section>

      <section>
        <h2>Catalogues additionnels</h2>

        {estRoot && (
          <form onSubmit={creerCatalogue} className="ligne-creation">
            <input placeholder="Nom du catalogue…" value={nomCatalogue} onChange={(e) => setNomCatalogue(e.target.value)} />
            <button type="submit">Créer</button>
          </form>
        )}

        <div className="liste-catalogues">
          {catalogues.map((c) => (
            <button
              key={c.id}
              className={c.id === catalogueActif ? 'actif' : ''}
              onClick={() => setCatalogueActif(c.id)}
            >
              {c.nom}
            </button>
          ))}
        </div>

        {catalogueActif && (
          <>
            {estRoot && (
              <form onSubmit={creerEntree} className="ligne-creation">
                <input
                  placeholder="Texte exact"
                  value={nouvelleEntree.texte_exact}
                  onChange={(e) => setNouvelleEntree({ ...nouvelleEntree, texte_exact: e.target.value })}
                  required
                />
                <input
                  placeholder="Description"
                  value={nouvelleEntree.description}
                  onChange={(e) => setNouvelleEntree({ ...nouvelleEntree, description: e.target.value })}
                />
                <button type="submit">Ajouter</button>
              </form>
            )}
            <div className="table-scroll">
            <table className="table-liste">
              <thead>
                <tr>
                  <th>Texte exact</th>
                  <th>Description</th>
                </tr>
              </thead>
              <tbody>
                {entrees.map((e) => (
                  <tr key={e.id}>
                    <td>{e.texte_exact}</td>
                    <td>{e.description}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            </div>
          </>
        )}
      </section>
    </div>
  )
}
