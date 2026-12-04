/* ============================================================
   Production Build Script — San Isidro College Reservation System
   Bundles, minifies, and obfuscates page JS & CSS into /dist
   without emitting source maps. Run `npm run build` after any
   edit to files inside js/ or css/.
   ============================================================ */

'use strict';

const fs = require('fs');
const path = require('path');
const { minify } = require('terser');
const JavaScriptObfuscator = require('javascript-obfuscator');
const CleanCSS = require('clean-css');

const ROOT = path.resolve(__dirname, '..');
const DIST_DIR = path.join(ROOT, 'dist');

const JS_BUNDLES = {
  home: [
    'js/core/protect.js',
    'js/core/firebase-config.js',
    'js/core/logger.js',
    'js/core/utils.js',
    'js/core/navbar.js',
    'js/models/settings-model.js',
    'js/models/facility-model.js',
    'js/models/booking-model.js',
    'js/views/calendar-view.js',
    'js/controllers/calendar-controller.js',
    'js/vue-apps/facilities-app.js'
  ],
  booking: [
    'js/core/protect.js',
    'js/core/firebase-config.js',
    'js/core/logger.js',
    'js/core/utils.js',
    'js/core/navbar.js',
    'js/models/facility-model.js',
    'js/models/classroom-model.js',
    'js/models/vehicle-model.js',
    'js/models/department-model.js',
    'js/models/equipment-model.js',
    'js/models/settings-model.js',
    'js/models/booking-model.js',
    'js/services/address-service.js',
    'js/services/pdf-service.js',
    'js/services/email-service.js',
    'js/services/rate-limit-service.js',
    'js/views/booking-form-view.js',
    'js/controllers/booking-controller.js'
  ],
  admin: [
    'js/core/protect.js',
    'js/core/firebase-config.js',
    'js/core/logger.js',
    'js/core/utils.js',
    'js/core/session.js',
    'js/models/auth-model.js',
    'js/models/user-model.js',
    'js/models/activity-log-model.js',
    'js/vue-apps/login-app.js'
  ],
  dashboard: [
    'js/core/protect.js',
    'js/core/firebase-config.js',
    'js/core/logger.js',
    'js/core/utils.js',
    'js/core/session.js',
    'js/core/idle-timeout.js',
    'js/models/auth-model.js',
    'js/models/user-model.js',
    'js/models/activity-log-model.js',
    'js/models/facility-model.js',
    'js/models/classroom-model.js',
    'js/models/vehicle-model.js',
    'js/models/driver-model.js',
    'js/models/department-model.js',
    'js/models/equipment-model.js',
    'js/models/settings-model.js',
    'js/models/booking-model.js',
    'js/services/pdf-service.js',
    'js/services/email-service.js',
    'js/services/notification-service.js',
    'js/views/ui-view.js',
    'js/views/dashboard-view.js',
    'js/views/admin-crud-view.js',
    'js/controllers/facility-controller.js',
    'js/controllers/vehicle-controller.js',
    'js/controllers/department-controller.js',
    'js/controllers/equipment-controller.js',
    'js/controllers/special-booking-controller.js',
    'js/controllers/settings-controller.js',
    'js/controllers/account-controller.js',
    'js/controllers/activity-log-controller.js',
    'js/controllers/data-management-controller.js',
    'js/controllers/dashboard-controller.js',
    'js/vue-apps/reports-app.js'
  ]
};

const CSS_BUNDLES = {
  home: [
    'css/core.css',
    'css/layout.css',
    'css/components.css',
    'css/landing.css',
    'css/responsive.css'
  ],
  booking: [
    'css/core.css',
    'css/layout.css',
    'css/components.css',
    'css/booking.css',
    'css/responsive.css'
  ],
  admin: [
    'css/core.css',
    'css/components.css',
    'css/admin.css',
    'css/responsive.css'
  ],
  dashboard: [
    'css/core.css',
    'css/components.css',
    'css/admin.css',
    'css/responsive.css'
  ]
};

const OBFUSCATOR_OPTIONS = {
  compact: true,
  controlFlowFlattening: false,
  deadCodeInjection: false,
  debugProtection: false,
  disableConsoleOutput: false,
  identifierNamesGenerator: 'hexadecimal',
  log: false,
  numbersToExpressions: false,
  renameGlobals: false,
  selfDefending: false,
  simplify: true,
  splitStrings: true,
  splitStringsChunkLength: 10,
  stringArray: true,
  stringArrayCallsTransform: true,
  stringArrayEncoding: ['base64'],
  stringArrayIndexShift: true,
  stringArrayRotate: true,
  stringArrayShuffle: true,
  stringArrayWrappersCount: 1,
  stringArrayWrappersType: 'variable',
  stringArrayThreshold: 0.75,
  unicodeEscapeSequence: false
};

function readProjectFile(relPath) {
  const fullPath = path.join(ROOT, relPath);
  if (!fs.existsSync(fullPath)) {
    throw new Error(`Missing source file: ${relPath}`);
  }
  return fs.readFileSync(fullPath, 'utf8');
}

async function buildJsBundle(name, files) {
  // Wrap all concatenated scripts inside a single IIFE so firebaseConfig,
  // db, auth, and EMAILJS_* remain private and inaccessible from Console.
  const combined = [
    '(function(){',
    ...files.map(f => readProjectFile(f) + ';'),
    '})();'
  ].join('\n');

  const terserResult = await minify(combined, {
    compress: {
      drop_debugger: true,
      dead_code: true,
      passes: 2
    },
    mangle: {
      toplevel: false
    },
    format: {
      comments: false
    },
    sourceMap: false
  });

  if (!terserResult || !terserResult.code) {
    throw new Error(`Terser failed for bundle: ${name}`);
  }

  const obfuscated = JavaScriptObfuscator.obfuscate(terserResult.code, OBFUSCATOR_OPTIONS);
  const finalCode = obfuscated.getObfuscatedCode();

  const outPath = path.join(DIST_DIR, `${name}.min.js`);
  fs.writeFileSync(outPath, finalCode, 'utf8');
  const kb = (Buffer.byteLength(finalCode, 'utf8') / 1024).toFixed(1);
  console.log(`  [JS]  dist/${name}.min.js (${files.length} files -> ${kb} KB)`);
}

function buildCssBundle(name, files) {
  const combined = files.map(f => readProjectFile(f)).join('\n');
  const clean = new CleanCSS({
    level: 2,
    inline: ['none'],
    sourceMap: false
  }).minify(combined);

  if (clean.errors && clean.errors.length > 0) {
    throw new Error(`CleanCSS failed for ${name}: ${clean.errors.join('; ')}`);
  }

  const outPath = path.join(DIST_DIR, `${name}.min.css`);
  fs.writeFileSync(outPath, clean.styles, 'utf8');
  const kb = (Buffer.byteLength(clean.styles, 'utf8') / 1024).toFixed(1);
  console.log(`  [CSS] dist/${name}.min.css (${files.length} files -> ${kb} KB)`);
}

async function main() {
  if (!fs.existsSync(DIST_DIR)) {
    fs.mkdirSync(DIST_DIR, { recursive: true });
  }

  console.log('Building production bundles into dist/ ...');
  for (const [name, files] of Object.entries(JS_BUNDLES)) {
    await buildJsBundle(name, files);
  }
  for (const [name, files] of Object.entries(CSS_BUNDLES)) {
    buildCssBundle(name, files);
  }
  console.log('Production build complete.');
}

main().catch(err => {
  console.error('Build failed:', err);
  process.exit(1);
});
