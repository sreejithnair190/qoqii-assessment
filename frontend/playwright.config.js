import { defineConfig, devices } from "@playwright/test";
import { randomBytes } from "node:crypto";

process.env.E2E_DATABASE ||= `goqii_browser_test_${randomBytes(8).toString("hex")}`;

export default defineConfig({
  testDir: "./tests/e2e",
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 30000,
  reporter: "list",
  globalSetup: "./tests/setup.js",
  use: {
    baseURL: "http://localhost:5174",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
  projects: [{ name: "chromium", use: { ...devices["Desktop Chrome"] } }],
  webServer: [
    {
      command:
        "php -S 127.0.0.1:8001 -t ../backend-php/public ../backend-php/router.php",
      url: "http://127.0.0.1:8001/api/health",
      reuseExistingServer: false,
      stderr: "ignore",
      env: {
        DB_DATABASE: process.env.E2E_DATABASE,
        APP_ENV: "test",
        APP_KEY: randomBytes(32).toString("hex"),
        APP_ORIGIN: "http://localhost:5174",
        COOKIE_SECURE: "false",
      },
    },
    {
      command: "npm run dev -- --port 5174 --bypass-lock",
      url: "http://localhost:5174",
      reuseExistingServer: false,
      env: { API_PROXY_TARGET: "http://127.0.0.1:8001" },
    },
  ],
});
