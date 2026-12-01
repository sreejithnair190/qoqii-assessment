import {
  Link,
  Navigate,
  Outlet,
  Route,
  Routes,
  useLocation,
} from "react-router";
import { useAuth } from "./auth/AuthContext";
import { Loading, Notice } from "./components/UI";
import Layout from "./components/Layout";
import AuthPage from "./pages/AuthPage";
import TasksPage from "./pages/TasksPage";
import AdminPage from "./pages/AdminPage";

function Protected({ admin = false }) {
  const { user } = useAuth();
  const location = useLocation();
  if (!user)
    return (
      <Navigate
        to="/login"
        replace
        state={{ from: location.pathname + location.search }}
      />
    );
  if (admin && user.role !== "admin") return <Navigate to="/tasks" replace />;
  return <Outlet />;
}

export default function App() {
  const { user, loading, error, retry } = useAuth();
  if (loading)
    return (
      <div className="startup">
        <Loading>Opening your workspace…</Loading>
      </div>
    );
  if (error)
    return (
      <main className="startup">
        <div>
          <h1>Let’s try that again.</h1>
          <Notice retry={retry}>{error}</Notice>
        </div>
      </main>
    );
  return (
    <Routes>
      <Route path="/login" element={<AuthPage key="login" />} />
      <Route path="/register" element={<AuthPage key="register" register />} />
      <Route element={<Protected />}>
        <Route element={<Layout />}>
          <Route path="/tasks" element={<TasksPage />} />
          <Route element={<Protected admin />}>
            <Route path="/admin" element={<AdminPage />} />
          </Route>
        </Route>
      </Route>
      <Route
        path="/"
        element={<Navigate to={user ? "/tasks" : "/login"} replace />}
      />
      <Route
        path="*"
        element={
          <main className="startup">
            <div>
              <h1>Page not found</h1>
              <p className="muted">There’s nothing at this address.</p>
              <Link className="button primary" to={user ? "/tasks" : "/login"}>
                Back to workspace
              </Link>
            </div>
          </main>
        }
      />
    </Routes>
  );
}
