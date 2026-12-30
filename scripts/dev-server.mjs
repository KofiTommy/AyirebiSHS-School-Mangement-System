import { spawn } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const args = process.argv.slice(2);
let host = '0.0.0.0';
let port = '7100';

for (let index = 0; index < args.length; index += 1) {
  const argument = args[index];
  if (argument === '--host' && args[index + 1]) {
    host = args[index + 1];
    index += 1;
  } else if (argument.startsWith('--host=')) {
    host = argument.slice('--host='.length);
  } else if (argument === '--port' && args[index + 1]) {
    port = args[index + 1];
    index += 1;
  } else if (argument.startsWith('--port=')) {
    port = argument.slice('--port='.length);
  }
}

if (!/^\d+$/.test(port) || Number(port) < 1 || Number(port) > 65535) {
  console.error(`Invalid preview port: ${port}`);
  process.exit(1);
}

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const phpBinary = process.env.PHP_BINARY || (process.platform === 'win32' ? 'C:\\xampp\\php\\php.exe' : 'php');
const server = spawn(phpBinary, ['-S', `${host}:${port}`, '-t', root], {
  cwd: root,
  stdio: 'inherit',
  windowsHide: true,
});

function stopServer() {
  if (!server.killed) {
    server.kill('SIGTERM');
  }
}

process.on('SIGINT', stopServer);
process.on('SIGTERM', stopServer);
server.on('error', (error) => {
  console.error(`Unable to start PHP preview server: ${error.message}`);
  process.exit(1);
});
server.on('exit', (code) => process.exit(code ?? 0));
