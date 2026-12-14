/* ============================================================
   Production Build Script — San Isidro College Reservation System
   Bundles, minifies, and obfuscates page JS & CSS into
   public/dist without emitting source maps. Run `npm run build`
   after any edit to files inside resources/js/ or resources/css/.
   Use `npm run build:dev` for fast non-obfuscated builds.
   ============================================================ */

'use strict';

const fs = require('fs');
const path = require('path');
const { minify } = require('terser');
const JavaScriptObfuscator = require('javascript-obfuscator');
const CleanCSS = require('clean-css');

const ROOT = path.resolve(__dirname, '..');
const DIST_DIR = path.join(ROOT, 'public', 'dist');
const IS_DEV = process.argv.includes('--dev');

const JS_BUNDLES = {
  home: [
    'resources/js/core/protect.js',
    'resources/js/core/api-client.js',
    'resources/js/core/logger.js',
    'resources/js/core/utils.js',
    'resources/js/models/requester-auth-model.js',
    'resources/js/core/navbar.js',
    'resources/js/models/settings-model.js',
    'resources/js/models/facility-model.js',
    'resources/js/models/booking-model.js',
    'resources/js/views/calendar-view.js',
    'resources/js/controllers/calendar-controller.js',
    'resources/js/vue-apps/facilities-app.js'
  ],
  portal: [
    'resources/js/core/protect.js',
    'resources/js/core/api-client.js',
    'resources/js/core/logger.js',
    'resources/js/core/utils.js',
    'resources/js/models/requester-auth-model.js',
    'resources/js/core/navbar.js',
    'resources/js/models/settings-model.js',
    'resources/js/models/facility-model.js',
    'resources/js/models/classroom-model.js',
    'resources/js/models/vehicle-model.js',
    'resources/js/models/department-model.js',
    'resources/js/models/equipment-model.js',
    'resources/js/models/booking-model.js',
    'resources/js/services/address-service.js',
    'resources/js/services/pdf-service.js',
    'resources/js/services/email-service.js',
    'resources/js/services/rate-limit-service.js',
    'resources/js/views/calendar-view.js',
    'resources/js/views/booking-form-view.js',
    'resources/js/controllers/booking-controller.js',
    'resources/js/controllers/portal-controller.js'
  ],
  booking: [
    'resources/js/core/protect.js',
    'resources/js/core/api-client.js',
    'resources/js/core/logger.js',
    'resources/js/core/utils.js',
    'resources/js/models/requester-auth-model.js',
    'resources/js/core/navbar.js',
    'resources/js/models/facility-model.js',
    'resources/js/models/classroom-model.js',
    'resources/js/models/vehicle-model.js',
    'resources/js/models/department-model.js',
    'resources/js/models/equipment-model.js',
    'resources/js/models/settings-model.js',
    'resources/js/models/booking-model.js',
    'resources/js/services/address-service.js',
    'resources/js/services/pdf-service.js',
    'resources/js/services/email-service.js',
    'resources/js/services/rate-limit-service.js',
    'resources/js/views/booking-form-view.js',
    'resources/js/controllers/booking-controller.js'
  ],
  admin: [
    'resources/js/core/protect.js',
    'resources/js/core/api-client.js',
    'resources/js/core/logger.js',
    'resources/js/core/utils.js',
    'resources/js/core/session.js',
    'resources/js/models/auth-model.js',
    'resources/js/models/user-model.js',
    'resources/js/models/activity-log-model.js',
    'resources/js/vue-apps/login-app.js'
  ],
  dashboard: [
    'resources/js/core/protect.js',
    'resources/js/core/api-client.js',
    'resources/js/core/logger.js',
    'resources/js/core/utils.js',
    'resources/js/core/session.js',
    'resources/js/core/idle-timeout.js',
    'resources/js/models/auth-model.js',
    'resources/js/models/user-model.js',
    'resources/js/models/activity-log-model.js',
    'resources/js/models/facility-model.js',
    'resources/js/models/classroom-model.js',
    'resources/js/models/vehicle-model.js',
    'resources/js/models/driver-model.js',
    'resources/js/models/department-model.js',
    'resources/js/models/equipment-model.js',
    'resources/js/models/settings-model.js',
    'resources/js/models/backup-model.js',
    'resources/js/models/booking-model.js',
    'resources/js/services/pdf-service.js',
    'resources/js/services/email-service.js',
    'resources/js/services/notification-service.js',
    'resources/js/views/ui-view.js',
    'resources/js/views/dashboard-view.js',
    'resources/js/views/admin-crud-view.js',
    'resources/js/controllers/facility-controller.js',
    'resources/js/controllers/vehicle-controller.js',
    'resources/js/controllers/department-controller.js',
    'resources/js/controllers/equipment-controller.js',
    'resources/js/controllers/special-booking-controller.js',
    'resources/js/controllers/settings-controller.js',
    'resources/js/controllers/account-controller.js',
    'resources/js/controllers/activity-log-controller.js',
    'resources/js/controllers/data-management-controller.js',
    'resources/js/controllers/dashboard-controller.js',
    'resources/js/vue-apps/reports-app.js'
  ]
};

const CSS_BUNDLES = {
  home: [
    'resources/css/core.css',
    'resources/css/layout.css',
    'resources/css/components.css',
    'resources/css/landing.css',
    'resources/css/responsive.css'
  ],
  booking: [
    'resources/css/core.css',
    'resources/css/layout.css',
    'resources/css/components.css',
    'resources/css/booking.css',
    'resources/css/responsive.css'
  ],
  portal: [
    'resources/css/core.css',
    'resources/css/layout.css',
    'resources/css/components.css',
    'resources/css/landing.css',
    'resources/css/booking.css',
    'resources/css/portal.css',
    'resources/css/responsive.css'
  ],
  admin: [
    'resources/css/core.css',
    'resources/css/components.css',
    'resources/css/admin.css',
    'resources/css/responsive.css'
  ],
  dashboard: [
    'resources/css/core.css',
    'resources/css/components.css',
    'resources/css/admin.css',
    'resources/css/responsive.css'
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
  // Wrap all concatenated scripts inside a single IIFE so internal module
  // helpers remain scoped cleanly out of the global namespace.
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

  let finalCode = terserResult.code;
  if (!IS_DEV) {
    const obfuscated = JavaScriptObfuscator.obfuscate(terserResult.code, OBFUSCATOR_OPTIONS);
    finalCode = obfuscated.getObfuscatedCode();
  }

  const outPath = path.join(DIST_DIR, `${name}.min.js`);
  fs.writeFileSync(outPath, finalCode, 'utf8');
  const kb = (Buffer.byteLength(finalCode, 'utf8') / 1024).toFixed(1);
  console.log(`  [JS]  public/dist/${name}.min.js (${files.length} files -> ${kb} KB${IS_DEV ? ' [dev]' : ''})`);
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
  console.log(`  [CSS] public/dist/${name}.min.css (${files.length} files -> ${kb} KB)`);
}

async function main() {
  if (!fs.existsSync(DIST_DIR)) {
    fs.mkdirSync(DIST_DIR, { recursive: true });
  }

  console.log(`Building ${IS_DEV ? 'development' : 'production'} bundles into public/dist/ ...`);
  for (const [name, files] of Object.entries(JS_BUNDLES)) {
    await buildJsBundle(name, files);
  }
  for (const [name, files] of Object.entries(CSS_BUNDLES)) {
    buildCssBundle(name, files);
  }
  console.log('Build complete.');
}

main().catch(err => {
  console.error('Build failed:', err);
  process.exit(1);
});
