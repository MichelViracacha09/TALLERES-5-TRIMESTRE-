require('dotenv').config();

const cors = require('cors');
const express = require('express');
const fs = require('node:fs');
const path = require('node:path');
const jwt = require('jsonwebtoken');

const app = express();
const PORT = Number(process.env.PORT || 3000);
const JWT_SECRET = process.env.JWT_SECRET;
const ADMIN_USERNAME = process.env.ADMIN_USERNAME;
const ADMIN_PASSWORD = process.env.ADMIN_PASSWORD;
const DATA_FILE = path.join(__dirname, 'data.json');

if (!JWT_SECRET || JWT_SECRET.length < 32) {
  throw new Error('Configura JWT_SECRET con al menos 32 caracteres en el archivo .env local.');
}
if (!ADMIN_USERNAME || !ADMIN_PASSWORD) {
  throw new Error('Configura ADMIN_USERNAME y ADMIN_PASSWORD en el archivo .env local.');
}

app.use(cors());
app.use(express.json());

function responderError(res, status, error, message) {
  return res.status(status).json({ success: false, status, error, message });
}

function leerDatos() {
  const contenido = fs.readFileSync(DATA_FILE, 'utf8');
  const datos = JSON.parse(contenido);
  if (!Array.isArray(datos)) throw new Error('data.json debe contener una lista JSON.');
  return datos;
}

function escribirDatos(datos) {
  fs.writeFileSync(DATA_FILE, `${JSON.stringify(datos, null, 2)}\n`, 'utf8');
}

function verificarToken(req, res, next) {
  const authorization = req.get('Authorization') || '';
  const match = authorization.match(/^Bearer\s+(\S+)$/i);
  if (!match) {
    return responderError(res, 401, 'Unauthorized', 'Envía un token válido en Authorization: Bearer <token>.');
  }

  jwt.verify(match[1], JWT_SECRET, (err, decoded) => {
    if (err) return responderError(res, 401, 'Unauthorized', 'Token inválido o expirado.');
    req.user = decoded;
    next();
  });
}

function obtenerId(valor) {
  if (!/^\d+$/.test(valor)) return null;
  const id = Number(valor);
  return Number.isSafeInteger(id) && id > 0 ? id : null;
}

app.post('/api/login', (req, res) => {
  const { username, password } = req.body || {};
  if (typeof username !== 'string' || typeof password !== 'string') {
    return responderError(res, 400, 'Bad Request', 'Envía username y password como texto.');
  }
  if (username !== ADMIN_USERNAME || password !== ADMIN_PASSWORD) {
    return responderError(res, 401, 'Unauthorized', 'Credenciales inválidas.');
  }

  const token = jwt.sign(
    { userId: 1, username: ADMIN_USERNAME, role: 'administrador' },
    JWT_SECRET,
    { expiresIn: '1h' }
  );
  return res.status(200).json({
    success: true,
    status: 200,
    message: 'Autenticación exitosa. Token generado.',
    token
  });
});

app.get('/api/tareas', verificarToken, (req, res, next) => {
  try {
    const tareas = leerDatos();
    return res.status(200).json({
      success: true,
      status: 200,
      message: `Acceso concedido para usuario: ${req.user.username}`,
      total: tareas.length,
      data: tareas
    });
  } catch (error) { return next(error); }
});

app.post('/api/tareas', verificarToken, (req, res, next) => {
  const { titulo } = req.body || {};
  if (typeof titulo !== 'string' || !titulo.trim()) {
    return responderError(res, 400, 'Bad Request', 'El campo titulo es obligatorio y debe ser texto.');
  }

  try {
    const tareas = leerDatos();
    const id = tareas.reduce((max, tarea) => Math.max(max, Number(tarea.id) || 0), 0) + 1;
    const nuevaTarea = { id, titulo: titulo.trim(), completado: false };
    tareas.push(nuevaTarea);
    escribirDatos(tareas);
    return res.status(201).json({ success: true, status: 201, message: 'Tarea creada con éxito.', data: nuevaTarea });
  } catch (error) { return next(error); }
});

app.put('/api/tareas/:id', verificarToken, (req, res, next) => {
  const id = obtenerId(req.params.id);
  if (!id) return responderError(res, 400, 'Bad Request', 'El id debe ser un entero positivo.');
  const body = req.body || {};
  if (body.titulo === undefined && body.completado === undefined) {
    return responderError(res, 400, 'Bad Request', 'Envía titulo o completado para actualizar.');
  }
  if (body.titulo !== undefined && (typeof body.titulo !== 'string' || !body.titulo.trim())) {
    return responderError(res, 400, 'Bad Request', 'titulo debe ser texto no vacío.');
  }
  if (body.completado !== undefined && typeof body.completado !== 'boolean') {
    return responderError(res, 400, 'Bad Request', 'completado debe ser booleano.');
  }

  try {
    const tareas = leerDatos();
    const index = tareas.findIndex((tarea) => tarea.id === id);
    if (index === -1) return responderError(res, 404, 'Not Found', `No se encontró la tarea con ID ${id}.`);
    if (body.titulo !== undefined) tareas[index].titulo = body.titulo.trim();
    if (body.completado !== undefined) tareas[index].completado = body.completado;
    escribirDatos(tareas);
    return res.status(200).json({ success: true, status: 200, message: 'Tarea actualizada correctamente.', data: tareas[index] });
  } catch (error) { return next(error); }
});

app.delete('/api/tareas/:id', verificarToken, (req, res, next) => {
  const id = obtenerId(req.params.id);
  if (!id) return responderError(res, 400, 'Bad Request', 'El id debe ser un entero positivo.');

  try {
    const tareas = leerDatos();
    const index = tareas.findIndex((tarea) => tarea.id === id);
    if (index === -1) return responderError(res, 404, 'Not Found', `No se encontró la tarea con ID ${id}.`);
    const [tareaEliminada] = tareas.splice(index, 1);
    escribirDatos(tareas);
    return res.status(200).json({ success: true, status: 200, message: 'Tarea eliminada con éxito.', data: tareaEliminada });
  } catch (error) { return next(error); }
});

app.use((req, res) => responderError(res, 404, 'Not Found', 'Ruta no encontrada.'));
app.use((error, req, res, next) => {
  if (res.headersSent) return next(error);
  if (error instanceof SyntaxError && error.status === 400 && 'body' in error) {
    return responderError(res, 400, 'Bad Request', 'El cuerpo debe ser JSON válido.');
  }
  console.error(error.message);
  return responderError(res, 500, 'Internal Server Error', 'No fue posible completar la operación.');
});

if (require.main === module) {
  app.listen(PORT, () => console.log(`API Node.js disponible en http://localhost:${PORT}/api`));
}

module.exports = app;