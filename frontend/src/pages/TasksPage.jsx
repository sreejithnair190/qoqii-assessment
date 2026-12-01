import { useEffect, useState } from "react";
import { useSearchParams } from "react-router";
import { api } from "../api/client";
import { useAuth } from "../auth/AuthContext";
import { useResource } from "../hooks/useResource";
import {
  dueDate,
  Icon,
  Loading,
  Notice,
  Pagination,
  statuses,
  StatusSelect,
} from "../components/UI";
import Modal from "../components/Modal";
import TaskDialog from "../components/TaskDialog";

export default function TasksPage() {
  const { user } = useAuth();
  const [params, setParams] = useSearchParams();
  const status = statuses.some(([value]) => value === params.get("status"))
    ? params.get("status")
    : "";
  const parsedPage = Number(params.get("page") || 1);
  const page =
    Number.isInteger(parsedPage) && parsedPage > 0 && parsedPage <= 1000000
      ? parsedPage
      : 1;
  const limit = [10, 20, 50].includes(Number(params.get("limit")))
    ? Number(params.get("limit"))
    : 10;
  const { response, loading, error, reload } = useResource(
    `/tasks?page=${page}&limit=${limit}${status ? `&status=${status}` : ""}`,
  );
  const [editing, setEditing] = useState(null);
  const [deleting, setDeleting] = useState(null);
  const [pending, setPending] = useState(false);
  const [actionError, setActionError] = useState("");
  const [success, setSuccess] = useState("");
  const admin = user.role === "admin";

  function query(changes) {
    const next = new URLSearchParams({
      ...(status ? { status } : {}),
      page: String(page),
      limit: String(limit),
      ...changes,
    });
    if (!next.get("status")) next.delete("status");
    setParams(next);
  }
  useEffect(() => {
    if (response && page > Math.max(1, response.meta.total_pages)) {
      setParams(
        (previous) => {
          const next = new URLSearchParams(previous);
          next.set("page", String(Math.max(1, response.meta.total_pages)));
          return next;
        },
        { replace: true },
      );
    }
  }, [response, page, setParams]);

  async function changeStatus(task, value) {
    setPending(true);
    setActionError("");
    setSuccess("");
    try {
      await api(`/tasks/${task.id}`, {
        method: "PATCH",
        body: { status: value },
      });
      setSuccess("Status updated.");
      reload();
    } catch (failure) {
      setActionError(failure.message);
    } finally {
      setPending(false);
    }
  }
  async function remove() {
    setPending(true);
    setActionError("");
    setSuccess("");
    try {
      await api(`/tasks/${deleting.id}`, { method: "DELETE" });
      setDeleting(null);
      setSuccess("Task deleted.");
      if (response?.data.length === 1 && page > 1)
        query({ page: String(page - 1) });
      else reload();
    } catch (failure) {
      setActionError(failure.message);
    } finally {
      setPending(false);
    }
  }
  const message = success ? <Notice kind="success">{success}</Notice> : null;
  return (
    <>
      <div className="page-heading">
        <div>
          <span className="eyebrow">YOUR WORKSPACE</span>
          <h1>
            {admin ? "All tasks" : "My tasks"}
            <span className="heading-dot">.</span>
          </h1>
          <p className="muted">
            {admin
              ? "Keep an eye on the work moving across your team."
              : "A clear view of what’s next. Let’s make some progress."}
          </p>
        </div>
        <button
          className="button primary"
          disabled={pending}
          onClick={() => {
            setActionError("");
            setEditing({ id: null });
          }}
        >
          <Icon name="plus" size={18} />
          New task
        </button>
      </div>
      {message}
      {actionError && !deleting && <Notice>{actionError}</Notice>}
      <section className="tasks-panel" aria-label="Task list">
        <div className="list-toolbar">
          <div
            className="filter-tabs"
            role="group"
            aria-label="Filter by status"
          >
            {[["", "All tasks"], ...statuses].map(([value, label]) => (
              <button
                key={value}
                className={status === value ? "active" : ""}
                aria-pressed={status === value}
                onClick={() => query({ status: value, page: "1" })}
              >
                {label}
              </button>
            ))}
          </div>
          <label className="page-size">
            Show
            <select
              aria-label="Tasks per page"
              value={limit}
              onChange={(event) =>
                query({ limit: event.target.value, page: "1" })
              }
            >
              {[10, 20, 50].map((value) => (
                <option key={value}>{value}</option>
              ))}
            </select>
          </label>
        </div>
        {loading ? (
          <Loading>Loading tasks…</Loading>
        ) : error ? (
          <div className="panel-message">
            <Notice retry={reload}>{error.message}</Notice>
          </div>
        ) : response.data.length === 0 ? (
          <div className="empty-state">
            <span className="empty-icon">
              <Icon name="tasks" size={30} />
            </span>
            <h2>
              {status ? "Nothing here just yet" : "A fresh page for your plans"}
            </h2>
            <p>
              {status
                ? "No tasks match this status. Try another filter or add a task."
                : "Add your first task and give your next step a place to live."}
            </p>
            <button
              className="button secondary"
              onClick={() => setEditing({ id: null })}
            >
              <Icon name="plus" size={18} />
              Create a task
            </button>
          </div>
        ) : (
          <>
            <div className="table-scroll">
              <table className="tasks-table">
                <thead>
                  <tr>
                    <th scope="col">Task</th>
                    <th scope="col">Status</th>
                    <th scope="col">Priority</th>
                    <th scope="col">Due date</th>
                    {admin && <th scope="col">Owner</th>}
                    <th scope="col">
                      <span className="sr-only">Actions</span>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {response.data.map((task) => (
                    <tr key={task.id}>
                      <td className="task-cell">
                        <div className="task-title-line">
                          <span className={`task-state-icon ${task.status}`}>
                            {task.status === "done" && (
                              <Icon name="check" size={12} />
                            )}
                          </span>
                          <button
                            className="task-title"
                            onClick={() => setEditing({ id: task.id })}
                            disabled={pending}
                          >
                            {task.title}
                          </button>
                        </div>
                        <p className="task-description">
                          {task.description || "No description added"}
                        </p>
                      </td>
                      <td data-label="Status">
                        <StatusSelect
                          value={task.status}
                          onChange={(value) => changeStatus(task, value)}
                          disabled={pending}
                          title={task.title}
                        />
                      </td>
                      <td data-label="Priority">
                        <span className={`priority ${task.priority}`}>
                          <span />
                          {task.priority}
                        </span>
                      </td>
                      <td className="due-date" data-label="Due date">
                        {dueDate(task.due_date)}
                      </td>
                      {admin && (
                        <td data-label="Owner">
                          <span className="owner-name">{task.owner_name}</span>
                        </td>
                      )}
                      <td>
                        <div className="row-actions">
                          <button
                            className="icon-button"
                            aria-label={`Edit ${task.title}`}
                            onClick={() => setEditing({ id: task.id })}
                            disabled={pending}
                          >
                            <Icon name="edit" size={17} />
                          </button>
                          <button
                            className="icon-button danger-icon"
                            aria-label={`Delete ${task.title}`}
                            onClick={() => {
                              setActionError("");
                              setDeleting(task);
                            }}
                            disabled={pending}
                          >
                            <Icon name="trash" size={17} />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination
              meta={response.meta}
              onPage={(value) => query({ page: String(value) })}
              disabled={pending}
            />
          </>
        )}
      </section>
      <p className="list-note">
        <Icon name="lock" size={14} />
        {admin
          ? "You can manage tasks for everyone in this workspace."
          : "Your tasks are visible to you and workspace administrators."}
      </p>
      {editing && (
        <TaskDialog
          key={editing.id || "new"}
          taskId={editing.id}
          onClose={() => setEditing(null)}
          onSave={(notice) => {
            setEditing(null);
            setSuccess(notice);
            reload();
          }}
        />
      )}
      {deleting && (
        <Modal
          title="Delete task?"
          subtitle="This action cannot be undone."
          busy={pending}
          onClose={() => setDeleting(null)}
        >
          <p className="delete-description">
            Delete <strong>{deleting.title}</strong> from your workspace?
          </p>
          {actionError && <Notice>{actionError}</Notice>}
          <div className="modal-actions">
            <button
              className="button secondary"
              disabled={pending}
              onClick={() => setDeleting(null)}
            >
              Cancel
            </button>
            <button
              className="button danger"
              disabled={pending}
              onClick={remove}
            >
              {pending ? "Deleting…" : "Delete task"}
            </button>
          </div>
        </Modal>
      )}
    </>
  );
}
