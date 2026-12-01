import { useState } from "react";
import { NavLink, Outlet, useLocation } from "react-router";
import { useAuth } from "../auth/AuthContext";
import { Brand, Icon, Notice } from "./UI";

export default function Layout() {
  const { user, logout } = useAuth();
  const { pathname } = useLocation();
  const [pending, setPending] = useState(false);
  const [error, setError] = useState("");
  async function signOut() {
    setPending(true);
    setError("");
    try {
      await logout();
    } catch (failure) {
      setError(failure.message);
    } finally {
      setPending(false);
    }
  }
  return (
    <div className="app-shell">
      <aside className="sidebar">
        <Brand />
        <span className="nav-label">WORKSPACE</span>
        <nav aria-label="Main navigation">
          <NavLink to="/tasks">
            <Icon name="tasks" />
            Tasks
          </NavLink>
          {user.role === "admin" && (
            <NavLink to="/admin">
              <Icon name="users" />
              Team overview
            </NavLink>
          )}
        </nav>
        <div className="sidebar-bottom">
          <div className="workspace-note">
            <Icon name="check" />
            <p>
              One task at a time.<span>Progress starts here.</span>
            </p>
          </div>
          <div className="profile">
            <span className="avatar">
              {user.name.trim().slice(0, 1).toUpperCase()}
            </span>
            <div>
              <strong title={user.name}>{user.name}</strong>
              <span>
                {user.role === "admin" ? "Administrator" : "Personal workspace"}
              </span>
            </div>
            <button
              className="icon-button"
              aria-label="Sign out"
              title="Sign out"
              disabled={pending}
              onClick={signOut}
            >
              <Icon name="logout" />
            </button>
          </div>
        </div>
      </aside>
      <div className="workspace">
        <header className="topbar">
          <span>
            Workspace <span className="breadcrumb-divider">/</span>
            <strong>
              {pathname.startsWith("/admin") ? "Team overview" : "Tasks"}
            </strong>
          </span>
          <span className="today">
            <Icon name="calendar" size={17} />
            {new Intl.DateTimeFormat(undefined, {
              month: "short",
              day: "numeric",
              year: "numeric",
            }).format(new Date())}
          </span>
        </header>
        <main className="main-content">
          {error && <Notice>{error}</Notice>}
          <Outlet />
        </main>
        <footer className="workspace-footer">
          A little progress, every day.
        </footer>
      </div>
    </div>
  );
}
