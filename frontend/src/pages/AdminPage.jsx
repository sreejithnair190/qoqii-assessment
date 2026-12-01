import { useState } from "react";
import { useResource } from "../hooks/useResource";
import { Icon, Loading, Notice, Pagination } from "../components/UI";

export default function AdminPage() {
  const [page, setPage] = useState(1);
  const { response, loading, error, reload } = useResource(
    `/admin/task-counts?page=${page}&limit=20`,
  );
  return (
    <>
      <div className="page-heading">
        <div>
          <span className="eyebrow">TEAM WORKSPACE</span>
          <h1>
            Team overview<span className="heading-dot">.</span>
          </h1>
          <p className="muted">
            See what’s in motion, and what’s already done.
          </p>
        </div>
        <button
          className="button secondary"
          onClick={reload}
          disabled={loading}
        >
          Refresh
        </button>
      </div>
      <section className="tasks-panel" aria-label="Task counts per user">
        <div className="section-heading">
          <span>
            <Icon name="users" />
            Tasks by owner
          </span>
          <span className="muted">
            {response ? `${response.meta.total} members` : ""}
          </span>
        </div>
        {loading ? (
          <Loading>Loading team overview…</Loading>
        ) : error ? (
          <div className="panel-message">
            <Notice retry={reload}>{error.message}</Notice>
          </div>
        ) : response.data.length === 0 ? (
          <div className="empty-state">
            <h2>No members on this page</h2>
            <button className="button secondary" onClick={() => setPage(1)}>
              Go to first page
            </button>
          </div>
        ) : (
          <>
            <div className="table-scroll">
              <table>
                <thead>
                  <tr>
                    <th scope="col">Member</th>
                    <th scope="col">Total tasks</th>
                    <th scope="col">To do</th>
                    <th scope="col">In progress</th>
                    <th scope="col">Done</th>
                  </tr>
                </thead>
                <tbody>
                  {response.data.map((user) => (
                    <tr key={user.id}>
                      <td>
                        <div className="member-name">
                          <span className="avatar small">
                            {user.name.slice(0, 1).toUpperCase()}
                          </span>
                          <span>
                            {user.name}
                            <span className="member-id">Member #{user.id}</span>
                          </span>
                        </div>
                      </td>
                      <td>
                        <strong>{user.total_tasks}</strong>
                      </td>
                      <td>{user.todo_tasks}</td>
                      <td>{user.in_progress_tasks}</td>
                      <td>
                        <span className="done-count">{user.done_tasks}</span>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination meta={response.meta} onPage={setPage} />
          </>
        )}
      </section>
    </>
  );
}
