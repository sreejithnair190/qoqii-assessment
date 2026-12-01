import { useState } from "react";
import { Link, Navigate, useLocation, useNavigate } from "react-router";
import { api } from "../api/client";
import { useAuth } from "../auth/AuthContext";
import { Brand, Field, fieldProps, Icon, Notice } from "../components/UI";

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
    const bytes = new TextEncoder().encode(values.password).length;
    if (
      bytes < (register ? 12 : 1) ||
      bytes > 72 ||
      values.password.includes("\0")
    )
      validation.password = register
        ? "Use a password between 12 and 72 bytes."
        : "Enter your password.";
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
      <aside className="auth-story">
        <Brand />
        <div className="auth-story-copy">
          <span className="eyebrow">MAKE ROOM FOR WHAT MATTERS</span>
          <h1>
            A clear space
            <br />
            for your next step.
          </h1>
          <p>
            Keep your tasks, priorities, and deadlines together. One focused day
            at a time.
          </p>
          <div className="story-card">
            <span className="story-check">
              <Icon name="check" />
            </span>
            <div>
              <strong>Make progress, your way.</strong>
              <span>A little structure. A lot more clarity.</span>
            </div>
          </div>
        </div>
        <span className="auth-footer">Your work. A little more organized.</span>
      </aside>
      <section className="auth-form-area">
        <div className="auth-mobile-brand">
          <Brand />
        </div>
        <div className="auth-form-card">
          <span className="form-symbol">
            <Icon name={register ? "users" : "lock"} size={24} />
          </span>
          <h2>{register ? "Create your account" : "Welcome back"}</h2>
          <p className="muted">
            {register
              ? "A fresh start for everything on your list."
              : "Sign in and pick up where you left off."}
          </p>
          {!register && expired && (
            <Notice kind="info">
              Your session expired. Please sign in again.
            </Notice>
          )}
          {!register && location.state?.registered && (
            <Notice kind="success">
              Account created. You can sign in now.
            </Notice>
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
                hint={
                  register
                    ? "At least 12 characters. Up to 72 bytes."
                    : undefined
                }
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
            {register ? "Already have an account? " : "New here? "}
            <Link to={register ? "/login" : "/register"}>
              {register ? "Sign in" : "Create an account"}
            </Link>
          </p>
        </div>
        <span className="auth-bottom-note">
          A calmer way to keep things moving.
        </span>
      </section>
    </main>
  );
}
