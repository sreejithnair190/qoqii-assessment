import { execFileSync, execSync } from "node:child_process";
import { fileURLToPath } from "node:url";

export default async function setup() {
  const script = fileURLToPath(
    new URL("./browser-database.php", import.meta.url),
  );
  const command = execSync('php -r "echo PHP_BINARY;"', {
    encoding: "utf8",
  }).trim();
  const options = { stdio: "inherit" };
  execFileSync(command, [script, "create", process.env.E2E_DATABASE], options);
  return async () => {
    execFileSync(command, [script, "drop", process.env.E2E_DATABASE], options);
  };
}
