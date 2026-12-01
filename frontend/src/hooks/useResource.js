import { useEffect, useState } from "react";
import { api } from "../api/client";

export function useResource(path) {
  const [attempt, setAttempt] = useState(0);
  const [state, setState] = useState({
    key: null,
    response: null,
    loading: true,
    error: null,
  });
  const key = `${path}:${attempt}`;
  useEffect(() => {
    const controller = new AbortController();
    setState({ key, response: null, loading: true, error: null });
    api(path, { signal: controller.signal })
      .then((response) => {
        if (!controller.signal.aborted)
          setState({ key, response, loading: false, error: null });
      })
      .catch((error) => {
        if (!controller.signal.aborted)
          setState({ key, response: null, loading: false, error });
      });
    return () => controller.abort();
  }, [path, attempt, key]);
  return {
    ...(state.key === key
      ? state
      : { response: null, loading: true, error: null }),
    reload: () => setAttempt((value) => value + 1),
  };
}
