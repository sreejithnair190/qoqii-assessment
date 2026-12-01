import { test, expect } from "@playwright/test";

const password = "Browser-test-password1";

async function login(page, account = "member") {
  await page.goto("/login");
  await page.getByLabel("Email address").fill(`${account}@example.test`);
  await page.getByLabel("Password", { exact: true }).fill(password);
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await expect(
    page.getByRole("heading", {
      name: account === "admin" ? "All tasks." : "My tasks.",
    }),
  ).toBeVisible();
}

test("protects routes and handles invalid login", async ({ page }) => {
  await page.goto("/tasks");
  await expect(page).toHaveURL(/\/login$/);
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await expect(page.getByText("Enter a valid email address.")).toBeVisible();
  await page.getByLabel("Email address").fill("missing@example.test");
  await page.getByLabel("Password", { exact: true }).fill("wrong-password");
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await expect(page.getByRole("alert")).toHaveText(
    "Invalid email or password.",
  );
});

test("registers, creates, edits, updates status and deletes a task", async ({
  page,
}) => {
  await page.goto("/register");
  await page.getByLabel("Full name").fill("Taylor User");
  await page.getByLabel("Email address").fill("taylor@example.test");
  await page.getByLabel("Password", { exact: true }).fill(password);
  await page.getByLabel("Confirm password").fill("not-the-same");
  await page
    .getByRole("button", { name: "Create account", exact: true })
    .click();
  await expect(page.getByText("Passwords do not match.")).toBeVisible();
  await page.getByLabel("Confirm password").fill(password);
  await page
    .getByRole("button", { name: "Create account", exact: true })
    .click();
  await expect(page.getByRole("status")).toContainText("Account created.");
  await page.getByLabel("Email address").fill("taylor@example.test");
  await page.getByLabel("Password", { exact: true }).fill(password);
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await expect(page.getByText("No tasks found")).toBeVisible();
  await expect(page.getByRole("link", { name: "Team overview" })).toHaveCount(
    0,
  );
  await page.getByRole("button", { name: "New task" }).click();
  const dialog = page.getByRole("dialog");
  await expect(dialog.getByLabel("Owner")).toHaveCount(0);
  await dialog
    .getByRole("button", { name: "Create task", exact: true })
    .click();
  await expect(dialog.getByText("Enter a title for your task.")).toBeVisible();
  await dialog
    .getByLabel("Title", { exact: true })
    .fill("Prepare project walkthrough");
  await dialog
    .getByLabel("Description")
    .fill("Explain the schema and permissions.");
  await dialog.getByLabel("Priority", { exact: true }).selectOption("high");
  await dialog.getByLabel("Due date").fill("2026-12-15");
  await dialog
    .getByRole("button", { name: "Create task", exact: true })
    .click();
  await expect(dialog).toHaveCount(0);
  await expect(
    page.getByRole("button", {
      name: "Prepare project walkthrough",
      exact: true,
    }),
  ).toBeVisible();
  await page
    .getByRole("button", {
      name: "Edit Prepare project walkthrough",
      exact: true,
    })
    .click();
  await expect(dialog.getByLabel("Title", { exact: true })).toHaveValue(
    "Prepare project walkthrough",
  );
  await dialog
    .getByLabel("Title", { exact: true })
    .fill("Review project walkthrough");
  await dialog.getByLabel("Description").fill("");
  await dialog.getByLabel("Due date").fill("");
  await dialog.getByRole("button", { name: "Save changes" }).click();
  await expect(
    page.getByRole("button", {
      name: "Review project walkthrough",
      exact: true,
    }),
  ).toBeVisible();
  await page
    .getByLabel("Status for Review project walkthrough")
    .selectOption("done");
  await expect(
    page.getByRole("status").filter({ hasText: "Status updated." }),
  ).toBeVisible();
  await page.getByRole("button", { name: "To do", exact: true }).click();
  await expect(page.getByText("No tasks found")).toBeVisible();
  await page.getByRole("button", { name: "Done", exact: true }).click();
  await expect(
    page.getByRole("button", {
      name: "Review project walkthrough",
      exact: true,
    }),
  ).toBeVisible();
  await page
    .getByRole("button", {
      name: "Delete Review project walkthrough",
      exact: true,
    })
    .click();
  await dialog.getByRole("button", { name: "Cancel", exact: true }).click();
  await expect(
    page.getByRole("button", {
      name: "Review project walkthrough",
      exact: true,
    }),
  ).toBeVisible();
  await page
    .getByRole("button", {
      name: "Delete Review project walkthrough",
      exact: true,
    })
    .click();
  await dialog
    .getByRole("button", { name: "Delete task", exact: true })
    .click();
  await expect(
    page.getByRole("status").filter({ hasText: "Task deleted." }),
  ).toBeVisible();
  await expect(page.getByText("No tasks found")).toBeVisible();
  await page.getByRole("button", { name: "Sign out" }).click();
  await expect(page).toHaveURL(/\/login/);
  await page.goto("/tasks");
  await expect(page).toHaveURL(/\/login/);
});

test("requires 12 characters and accepts long passwords", async ({ page }) => {
  await page.goto("/register");
  await page.getByLabel("Full name").fill("Long Password User");
  await page.getByLabel("Email address").fill("long-password@example.test");
  await page.getByLabel("Password", { exact: true }).fill("short-pass");
  await page.getByLabel("Confirm password").fill("short-pass");
  await page
    .getByRole("button", { name: "Create account", exact: true })
    .click();
  await expect(page.locator("#password-error")).toHaveText(
    "Use at least 12 characters.",
  );
  const longPassword = "a".repeat(72) + "💜".repeat(60) + "-end";
  await page.getByLabel("Password", { exact: true }).fill(longPassword);
  await page.getByLabel("Confirm password").fill(longPassword);
  await page
    .getByRole("button", { name: "Create account", exact: true })
    .click();
  await expect(page.getByRole("status")).toContainText("Account created.");
  await page.getByLabel("Email address").fill("long-password@example.test");
  await page
    .getByLabel("Password", { exact: true })
    .fill(longPassword + "-wrong");
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await expect(page.getByRole("alert")).toHaveText(
    "Invalid email or password.",
  );
  await page.getByLabel("Password", { exact: true }).fill(longPassword);
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await expect(page.getByRole("heading", { name: "My tasks." })).toBeVisible();
});

test("paginates, restores sessions and protects admin routes", async ({
  page,
}) => {
  await login(page);
  await expect(page.getByText("Page 1 of 2")).toBeVisible();
  await page.getByRole("button", { name: "Next", exact: true }).click();
  await expect(page.getByText("Page 2 of 2")).toBeVisible();
  await page.reload();
  await expect(page.getByText("Page 2 of 2")).toBeVisible();
  await page.getByRole("button", { name: "In progress", exact: true }).click();
  await expect(page).toHaveURL(/page=1/);
  await expect(page.getByText("Page 1 of 1")).toBeVisible();
  await page.goto("/admin");
  await expect(page).toHaveURL(/\/tasks/);
  await expect(page.getByRole("link", { name: "Team overview" })).toHaveCount(
    0,
  );
});

test("admin assigns ownership and views team counts", async ({
  page,
  browser,
}, testInfo) => {
  await login(page, "admin");
  await page.getByRole("button", { name: "New task" }).click();
  const dialog = page.getByRole("dialog");
  await dialog.getByLabel("Title", { exact: true }).fill("Assigned by admin");
  await dialog
    .getByLabel("Owner", { exact: true })
    .selectOption({ label: "Jamie Lee (#3)" });
  await dialog
    .getByRole("button", { name: "Create task", exact: true })
    .click();
  await expect(
    page.getByRole("button", { name: "Assigned by admin", exact: true }),
  ).toBeVisible();
  await expect(
    page.getByRole("row").filter({ hasText: "Assigned by admin" }),
  ).toContainText("Jamie Lee");
  await page.screenshot({
    path: testInfo.outputPath("tasks-desktop.png"),
    fullPage: true,
  });
  await page.getByRole("link", { name: "Team overview" }).click();
  await expect(
    page.getByRole("heading", { name: "Team overview." }),
  ).toBeVisible();
  await expect(
    page.getByRole("row").filter({ hasText: "Jamie Lee" }),
  ).toContainText("1");
  const context = await browser.newContext();
  const otherPage = await context.newPage();
  await login(otherPage, "other");
  await expect(
    otherPage.getByRole("button", { name: "Assigned by admin", exact: true }),
  ).toBeVisible();
  await context.close();
});

test("shows retry and permission errors, and handles session expiry", async ({
  page,
}) => {
  await login(page);
  await page.route("**/api/tasks?**", (route) =>
    route.fulfill({
      status: 500,
      contentType: "application/json",
      body: JSON.stringify({
        error: { message: "Please try loading tasks again." },
      }),
    }),
  );
  await page.reload();
  await expect(page.getByRole("alert")).toContainText(
    "We could not complete your request. Please try again.",
  );
  await page.unroute("**/api/tasks?**");
  await page.getByRole("button", { name: "Try again" }).click();
  await expect(page.getByRole("table")).toBeVisible();
  await page
    .getByRole("button", { name: "Edit Review task 12", exact: true })
    .click();
  await page.route("**/api/tasks/12", (route) =>
    route.fulfill({
      status: 403,
      contentType: "application/json",
      body: JSON.stringify({
        error: { code: "FORBIDDEN", message: "Forbidden" },
      }),
    }),
  );
  await page
    .getByRole("dialog")
    .getByRole("button", { name: "Save changes" })
    .click();
  await expect(page.getByRole("dialog").getByRole("alert")).toContainText(
    "You no longer have permission",
  );
  await page.getByRole("button", { name: "Close dialog" }).click();
  await page.unroute("**/api/tasks/12");
  await page.route("**/api/tasks?**", (route) =>
    route.fulfill({
      status: 401,
      contentType: "application/json",
      body: JSON.stringify({
        error: { code: "UNAUTHENTICATED", message: "Login is required." },
      }),
    }),
  );
  await page.getByRole("button", { name: "To do", exact: true }).click();
  await expect(page).toHaveURL(/\/login/);
  await expect(page.getByRole("status")).toContainText("Your session expired.");
});

test("renders a usable mobile layout without page overflow", async ({
  page,
}, testInfo) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  await expect(page.getByRole("button", { name: "New task" })).toBeVisible();
  expect(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= window.innerWidth,
    ),
  ).toBe(true);
  await page.screenshot({
    path: testInfo.outputPath("tasks-mobile.png"),
    fullPage: true,
  });
  await page.getByRole("button", { name: "New task" }).click();
  await expect(page.getByRole("dialog")).toBeVisible();
  await page.keyboard.press("Escape");
  await expect(page.getByRole("dialog")).toHaveCount(0);
});

test("refreshes stale CSRF tokens and moves back after deleting the final page", async ({
  page,
}) => {
  await login(page);
  await page.getByRole("button", { name: "New task" }).click();
  // Rotate the cookie outside the app to exercise its automatic CSRF recovery.
  await page.request.get("/api/auth/csrf");
  await page.getByLabel("Title", { exact: true }).fill("CSRF recovery task");
  await page
    .getByRole("dialog")
    .getByRole("button", { name: "Create task", exact: true })
    .click();
  await expect(
    page.getByRole("button", { name: "CSRF recovery task", exact: true }),
  ).toBeVisible();
  await page
    .getByRole("button", { name: "Delete CSRF recovery task", exact: true })
    .click();
  await page
    .getByRole("dialog")
    .getByRole("button", { name: "Delete task", exact: true })
    .click();
  await expect(page.getByText("Page 1 of 2")).toBeVisible();
  await page.getByRole("button", { name: "Next", exact: true }).click();
  await expect(page.getByText("Page 2 of 2")).toBeVisible();
  for (const title of ["Review task 2", "Review task 1"]) {
    await page
      .getByRole("button", { name: `Delete ${title}`, exact: true })
      .click();
    await page
      .getByRole("dialog")
      .getByRole("button", { name: "Delete task", exact: true })
      .click();
    await expect(page.getByRole("dialog")).toHaveCount(0);
    await expect(
      page.getByRole("button", { name: `Delete ${title}`, exact: true }),
    ).toHaveCount(0);
  }
  await expect(page.getByText("Page 1 of 1")).toBeVisible();
});
