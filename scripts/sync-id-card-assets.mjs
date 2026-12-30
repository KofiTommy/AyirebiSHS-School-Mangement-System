import { copyFileSync, mkdirSync } from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const source = path.join(root, 'node_modules', 'html-to-image');
const destination = path.join(root, 'js', 'vendor');
mkdirSync(destination, { recursive: true });
copyFileSync(path.join(source, 'dist', 'html-to-image.js'), path.join(destination, 'html-to-image.js'));
copyFileSync(path.join(source, 'LICENSE'), path.join(destination, 'html-to-image-LICENSE.txt'));
console.log('Student ID card browser assets are ready.');
