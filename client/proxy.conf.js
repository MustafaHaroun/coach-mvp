// Dev server proxy: the API is served on the same origin as the app (like in production),
// so Sanctum cookies and Angular's XSRF handling work without CORS.
const target = process.env.API_URL || 'http://localhost:8000';

module.exports = {
  '/api': { target, secure: false },
  '/sanctum': { target, secure: false },
};
