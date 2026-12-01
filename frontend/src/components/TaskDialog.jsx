import { useEffect, useState } from "react";
import { api } from "../api/client";
import { useAuth } from "../auth/AuthContext";
import { useResource } from "../hooks/useResource";
import Modal from "./Modal";
import { Field, fieldProps, Loading, Notice, statuses } from "./UI";

function OwnerPicker({ value, onChange, error, disabled }) {
  const [page, setPage] = useState(1);
  const [users, setUsers] = useState([]);
  const {
    response,
    loading,
    error: loadError,
    reload,
  } = useResource(`/admin/users?page=${page}&limit=100`);
  useEffect(() => {
    if (response)
      setUsers((previous) => [
        ...new Map(
          [...previous, ...response.data].map((user) => [user.id, user]),
        ).values(),
      ]);
  }, [response]);
  return (
    <Field label="Owner" name="user_id" error={error}>
      <select
        id="user_id"
        name="user_id"
        value={value}
        onChange={onChange}
        disabled={disabled}
        aria-invalid={!!error}
        aria-describedby={error ? "user_id-error" : undefined}
      >
        {!users.some((user) => user.id === Number(value)) && (
          <option value={value}>User #{value}</option>
        )}
        {users.map((user) => (
          <option key={user.id} value={user.id}>
            {user.name} (#{user.id})
          </option>
        ))}
      </select>
      {loading && (
        <span className="field-hint" role="status">
          Loading owners…
        </span>
      )}
      {loadError && <Notice retry={reload}>{loadError.message}</Notice>}
      {response?.meta.page < response?.meta.total_pages && (
        <button
          type="button"
          className="text-button"
          disabled={disabled || loading}
          onClick={() => setPage((previous) => previous + 1)}
        >
          Load more owners
        </button>
      )}
    </Field>
  );
}

function TaskForm({ task, onSave, onClose, setBusy }) {
  const { user } = useAuth();
  const [values, setValues] = useState({
    title: task?.title || "",
    description: task?.description || "",
    status: task?.status || "todo",
    priority: task?.priority || "medium",
    due_date: task?.due_date || "",
    user_id: task?.user_id || user.id,
  });
  const [errors, setErrors] = useState({});
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  function change(event) {
    const { name, value } = event.target;
    setValues((previous) => ({ ...previous, [name]: value }));
    setErrors((previous) => ({ ...previous, [name]: undefined }));
  }
  async function submit(event) {
    event.preventDefault();
    const validation = {};
    if (!values.title.trim()) validation.title = "Enter a title for your task.";
    else if ([...values.title.trim()].length > 255)
      validation.title = "Keep the title within 255 characters.";
    else if (values.title.includes("\0"))
      validation.title = "Remove unsupported characters from the title.";
    if ([...values.description].length > 10000)
      validation.description = "Keep the description within 10,000 characters.";
    else if (values.description.includes("\0"))
      validation.description =
        "Remove unsupported characters from the description.";
    if (values.due_date && !/^[1-9]\d{3}-\d{2}-\d{2}$/.test(values.due_date))
      validation.due_date = "Choose a valid due date, or leave it empty.";
    setErrors(validation);
    setError("");
    if (Object.keys(validation).length) return;
    setPending(true);
    setBusy(true);
    const body = {
      title: values.title.trim(),
      description: values.description || null,
      status: values.status,
      priority: values.priority,
      due_date: values.due_date || null,
      ...(user.role === "admin" ? { user_id: Number(values.user_id) } : {}),
    };
    try {
      await api(task ? `/tasks/${task.id}` : "/tasks", {
        method: task ? "PATCH" : "POST",
        body,
      });
      onSave(task ? "Task updated." : "Task created.");
    } catch (failure) {
      setErrors(failure.fields || {});
      setError(
        failure.code === "FORBIDDEN"
          ? "You no longer have permission to change this task."
          : failure.message,
      );
    } finally {
      setPending(false);
      setBusy(false);
    }
  }
  return (
    <form onSubmit={submit} noValidate>
      {error && <Notice>{error}</Notice>}
      <fieldset disabled={pending}>
        <Field label="Title" name="title" error={errors.title}>
          <input
            {...fieldProps("title", errors)}
            value={values.title}
            onChange={change}
            maxLength={255}
            placeholder="What needs to get done?"
            autoFocus
          />
        </Field>
        <Field
          label="Description"
          name="description"
          error={errors.description}
        >
          <textarea
            {...fieldProps("description", errors)}
            rows={4}
            value={values.description}
            onChange={change}
            maxLength={10000}
            placeholder="Add a few details (optional)"
          />
        </Field>
        <div className="form-grid">
          <Field label="Status" name="status" error={errors.status}>
            <select
              {...fieldProps("status", errors)}
              value={values.status}
              onChange={change}
            >
              {statuses.map(([key, label]) => (
                <option key={key} value={key}>
                  {label}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Priority" name="priority" error={errors.priority}>
            <select
              {...fieldProps("priority", errors)}
              value={values.priority}
              onChange={change}
            >
              {["low", "medium", "high"].map((value) => (
                <option key={value} value={value}>
                  {value[0].toUpperCase() + value.slice(1)}
                </option>
              ))}
            </select>
          </Field>
        </div>
        <Field label="Due date" name="due_date" error={errors.due_date}>
          <input
            {...fieldProps("due_date", errors)}
            type="date"
            min="1000-01-01"
            max="9999-12-31"
            value={values.due_date}
            onChange={change}
          />
        </Field>
        {user.role === "admin" && (
          <OwnerPicker
            value={values.user_id}
            onChange={change}
            error={errors.user_id}
            disabled={pending}
          />
        )}
        <div className="modal-actions">
          <button type="button" className="button secondary" onClick={onClose}>
            Cancel
          </button>
          <button type="submit" className="button primary">
            {pending ? "Saving…" : task ? "Save changes" : "Create task"}
          </button>
        </div>
      </fieldset>
    </form>
  );
}

function EditForm({ id, ...props }) {
  const { response, loading, error, reload } = useResource(`/tasks/${id}`);
  if (loading) return <Loading>Loading task…</Loading>;
  if (error) return <Notice retry={reload}>{error.message}</Notice>;
  return <TaskForm task={response.data} {...props} />;
}

export default function TaskDialog({ taskId, onSave, onClose }) {
  const [busy, setBusy] = useState(false);
  const props = { onSave, onClose, setBusy };
  return (
    <Modal
      title={taskId ? "Edit task" : "New task"}
      onClose={onClose}
      busy={busy}
    >
      {taskId ? <EditForm id={taskId} {...props} /> : <TaskForm {...props} />}
    </Modal>
  );
}
