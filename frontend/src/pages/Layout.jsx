import { NavLink, Outlet, Navigate, Link } from 'react-router-dom'
import { useAuth } from '../AuthContext'
import logoArcade from '../assets/logo-arcade.svg'

export function RouteProtegee() {
  const { utilisateur, chargement } = useAuth()
  if (chargement) return <p className="chargement">Chargement…</p>
  if (!utilisateur) return <Navigate to="/connexion" replace />
  return <Layout />
}

function Layout() {
  const { utilisateur, deconnexion, aLaPermission } = useAuth()

  return (
    <div className="app">
      <div className="zone-logo">
        <Link to="/tableau-de-bord" className="lien-logo">
          <img src={logoArcade} alt="L'Arcade" className="logo" />
        </Link>
        <nav className="nav-laterale nav-survol">
          <NavLink to="/tableau-de-bord">Tableau de bord</NavLink>
          <NavLink to="/scripts">Espace de travail</NavLink>
          <NavLink to="/planning">Planning</NavLink>
          <NavLink to="/blocs">Blocs &amp; catalogues</NavLink>
          <NavLink to="/charte">Charte DA</NavLink>
          {aLaPermission('envoyer_message') && <NavLink to="/messages">Messages</NavLink>}
          {utilisateur.est_root && <NavLink to="/comptes">Comptes</NavLink>}
          <div className="nav-bas">
            <NavLink to="/reglages">Réglages</NavLink>
            <span>{utilisateur.nom_affiche}</span>
            <button onClick={deconnexion}>Déconnexion</button>
          </div>
        </nav>
      </div>
      <main className="contenu">
        <Outlet />
      </main>
    </div>
  )
}
