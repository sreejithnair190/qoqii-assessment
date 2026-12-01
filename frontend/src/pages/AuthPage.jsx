import { useState } from "react";
import { Link, Navigate, useLocation, useNavigate } from "react-router";
import { api } from "../api/client";
import { useAuth } from "../auth/AuthContext";
import { Field, fieldProps, Notice } from "../components/UI";

export default function AuthPage({ register = false }) {
  const { user, login, expired } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();
  const [values, setValues] = useState({
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
  });
  const [errors, setErrors] = useState({});
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  if (user) return <Navigate to="/tasks" replace />;

  function change(event) {
    const { name, value } = event.target;
    setValues((previous) => ({ ...previous, [name]: value }));
    setErrors((previous) => ({ ...previous, [name]: undefined }));
  }

  async function submit(event) {
    event.preventDefault();
    const validation = {};
    if (
      register &&
      (!values.name.trim() || [...values.name.trim()].length > 100)
    )
      validation.name = "Enter your name (up to 100 characters).";
    if (
      !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email.trim()) ||
      values.email.length > 254
    )
      validation.email = "Enter a valid email address.";
    if (!values.password) validation.password = "Enter your password.";
    else if (register && [...values.password].length < 12)
      validation.password = "Use at least 12 characters.";
    else if (values.password.includes("\0"))
      validation.password = "Please choose a different password.";
    if (register && values.password !== values.password_confirmation)
      validation.password_confirmation = "Passwords do not match.";
    setErrors(validation);
    setError("");
    if (Object.keys(validation).length) return;
    setPending(true);
    try {
      if (register) {
        await api("/auth/register", {
          method: "POST",
          body: {
            ...values,
            name: values.name.trim(),
            email: values.email.trim(),
          },
          quiet401: true,
        });
        navigate("/login", { replace: true, state: { registered: true } });
      } else {
        await login({ email: values.email.trim(), password: values.password });
        const destination = location.state?.from;
        navigate(
          destination?.startsWith("/") && !destination.startsWith("//")
            ? destination
            : "/tasks",
          { replace: true },
        );
      }
    } catch (failure) {
      setErrors(failure.fields || {});
      setError(failure.message);
    } finally {
      setPending(false);
    }
  }

  return (
    <main className="auth-page">
      <section className="auth-form-card" aria-labelledby="auth-title">
        <p className="auth-app-name">Task Manager</p>
        <h1 id="auth-title">{register ? "Create account" : "Sign in"}</h1>
        {!register && expired && (
          <Notice kind="info">
            Your session expired. Please sign in again.
          </Notice>
        )}
        {!register && location.state?.registered && (
          <Notice kind="success">Account created. You can sign in now.</Notice>
        )}
        {error && <Notice>{error}</Notice>}
        <form onSubmit={submit} noValidate>
          <fieldset disabled={pending}>
            {register && (
              <Field label="Full name" name="name" error={errors.name}>
                <input
                  {...fieldProps("name", errors)}
                  autoComplete="name"
                  maxLength={100}
                  value={values.name}
                  onChange={change}
                  placeholder="Your name"
                />
              </Field>
            )}
            <Field label="Email address" name="email" error={errors.email}>
              <input
                {...fieldProps("email", errors)}
                type="email"
                autoComplete="email"
                maxLength={254}
                value={values.email}
                onChange={change}
                placeholder="you@example.com"
              />
            </Field>
            <Field
              label="Password"
              name="password"
              error={errors.password}
              hint={register ? "Use at least 12 characters." : undefined}
            >
              <input
                {...fieldProps("password", errors)}
                type="password"
                autoComplete={register ? "new-password" : "current-password"}
                value={values.password}
                onChange={change}
              />
            </Field>
            {register && (
              <Field
                label="Confirm password"
                name="password_confirmation"
                error={errors.password_confirmation}
              >
                <input
                  {...fieldProps("password_confirmation", errors)}
                  type="password"
                  autoComplete="new-password"
                  value={values.password_confirmation}
                  onChange={change}
                />
              </Field>
            )}
            <button className="button primary full" type="submit">
              {pending
                ? register
                  ? "Creating account…"
                  : "Signing in…"
                : register
                  ? "Create account"
                  : "Sign in"}
            </button>
          </fieldset>
        </form>
        <p className="auth-switch">
          {register ? "Already have an account? " : "Don't have an account? "}
          <Link to={register ? "/login" : "/register"}>
            {register ? "Sign in" : "Create an account"}
          </Link>
        </p>
      </section>
    </main>
  );
}
