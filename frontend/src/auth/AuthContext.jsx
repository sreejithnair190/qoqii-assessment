import { createContext, useContext, useEffect, useState } from "react";
import { api, clearCsrf } from "../api/client";

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [expired, setExpired] = useState(false);
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError("");
    api("/auth/me", { signal: controller.signal, quiet401: true })
      .then(({ data }) => {
        if (!controller.signal.aborted) setUser(data);
      })
      .catch((failure) => {
        if (controller.signal.aborted) return;
        if (failure.status === 401) setUser(null);
        else setError(failure.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [attempt]);

  useEffect(() => {
    const expire = () => {
      setUser(null);
      setExpired(true);
    };
    window.addEventListener("auth:expired", expire);
    return () => window.removeEventListener("auth:expired", expire);
  }, []);

  async function login(values) {
    const { data } = await api("/auth/login", {
      method: "POST",
      body: values,
      quiet401: true,
    });
    setUser(data.user);
    setExpired(false);
  }

  async function logout() {
    try {
      await api("/auth/logout", { method: "POST" });
    } catch (failure) {
      if (failure.status !== 401) throw failure;
    }
    clearCsrf();
    setUser(null);
    setExpired(false);
  }

  return (
    <AuthContext.Provider
      value={{
        user,
        loading,
        error,
        expired,
        login,
        logout,
        retry: () => setAttempt((value) => value + 1),
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export const useAuth = () => useContext(AuthContext);
