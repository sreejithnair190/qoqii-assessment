let csrfToken = null;
let csrfRequest = null;

export class ApiError extends Error {
  constructor(message, status = 0, code = "NETWORK_ERROR", fields = {}) {
    super(message);
    this.status = status;
    this.code = code;
    this.fields = fields;
  }
}

export function clearCsrf() {
  csrfToken = null;
}

async function csrf() {
  if (!csrfRequest) {
    csrfRequest = api("/auth/csrf", { quiet401: true })
      .then(({ data }) => {
        csrfToken = data.csrf_token;
        return csrfToken;
      })
      .finally(() => {
        csrfRequest = null;
      });
  }
  return csrfRequest;
}

export async function api(
  path,
  { method = "GET", body, signal, quiet401 = false, retryCsrf = true } = {},
) {
  const mutating = !["GET", "HEAD"].includes(method);
  if (mutating && !csrfToken) await csrf();
  let response;
  try {
    response = await fetch(`/api${path}`, {
      method,
      credentials: "same-origin",
      signal,
      headers: {
        Accept: "application/json",
        ...(body !== undefined ? { "Content-Type": "application/json" } : {}),
        ...(mutating ? { "X-CSRF-Token": csrfToken } : {}),
      },
      ...(body !== undefined ? { body: JSON.stringify(body) } : {}),
    });
  } catch (error) {
    if (error.name === "AbortError") throw error;
    throw new ApiError(
      "Could not connect. Check your connection and try again.",
    );
  }
  const payload =
    response.status === 204 ? null : await response.json().catch(() => null);
  if (
    response.status === 403 &&
    payload?.error?.code === "CSRF_FAILED" &&
    retryCsrf
  ) {
    await csrf();
    return api(path, { method, body, signal, quiet401, retryCsrf: false });
  }
  if (!response.ok) {
    if (response.status === 401 && !quiet401) {
      clearCsrf();
      window.dispatchEvent(new Event("auth:expired"));
    }
    const fallback =
      response.status >= 500
        ? "We could not complete your request. Please try again."
        : "Something went wrong. Please try again.";
    throw new ApiError(
      response.status >= 500 ? fallback : payload?.error?.message || fallback,
      response.status,
      payload?.error?.code,
      response.status >= 500 ? {} : payload?.error?.fields,
    );
  }
  if (
    response.status !== 204 &&
    (!payload || typeof payload !== "object" || !Object.hasOwn(payload, "data"))
  )
    throw new ApiError(
      "We could not load this page. Please refresh it and try again.",
    );
  if (payload?.data?.csrf_token) csrfToken = payload.data.csrf_token;
  return payload;
}
