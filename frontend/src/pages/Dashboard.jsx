import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { appelApi } from '../api'
import { useAuth } from '../AuthContext'

export default function Dashboard() {
  const { utilisateur } = useAuth()
  const [scripts, setScripts] = useState([])
  const [ateliers, setAteliers] = useState([])
  const [videos, setVideos] = useState([])
  const [charte, setCharte] = useState('')

  useEffect(() => {
    appelApi('/scripts').then((d) => setScripts(d.scripts))
    appelApi('/ateliers').then((d) => setAteliers(d.ateliers))
    appelApi('/charte').then((d) => setCharte(d.charte.contenu_markdown || ''))
  }, [])

  const parStatut = (statut) => scripts.filter((s) => s.statut === statut).length
  const ateliersEnRetard = ateliers.filter((a) => a.en_retard)
  const scriptsEnRelecture = scripts.filter((s) => s.statut === 'en_relecture')

  return (
    <div>
      <h1>Bonjour {utilisateur.nom_affiche}</h1>

      <section>
        <h2>Statistiques</h2>
        <div className="grille-stats">
          <div className="carte-stat">
            <span className="chiffre">{scripts.length}</span>
            <span>espaces de travail</span>
          </div>
          <div className="carte-stat">
            <span className="chiffre">{parStatut('valide')}</span>
            <span>validés</span>
          </div>
          <div className="carte-stat">
            <span className="chiffre">{parStatut('en_relecture')}</span>
            <span>en relecture</span>
          </div>
          <div className="carte-stat">
            <span className="chiffre">{ateliersEnRetard.length}</span>
            <span>ateliers en retard</span>
          </div>
        </div>
      </section>

      <section>
        <h2>À traiter</h2>
        {ateliersEnRetard.length === 0 && scriptsEnRelecture.length === 0 && <p>Rien à signaler.</p>}
        <ul className="liste-taches">
          {ateliersEnRetard.map((a) => (
            <li key={`atelier-${a.id}`}>
              <Link to="/planning">Atelier en retard : {a.nom}</Link>
            </li>
          ))}
          {scriptsEnRelecture.map((s) => (
            <li key={`script-${s.id}`}>
              <Link to={`/scripts/${s.id}`}>À relire : {s.titre}</Link>
            </li>
          ))}
        </ul>
      </section>

      <section>
        <h2>Charte DA</h2>
        <p className="apercu-charte">
          {charte ? charte.slice(0, 200) + (charte.length > 200 ? '…' : '') : 'Aucun contenu pour l\'instant.'}
        </p>
        <Link to="/charte">Voir la charte complète →</Link>
      </section>
    </div>
  )
}
