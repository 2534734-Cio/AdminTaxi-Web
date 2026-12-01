const express = require('express');
const cors = require('cors');
const jwt = require('jsonwebtoken');
const bcrypt = require('bcryptjs');
require('dotenv').config();

const { sql, getPool, mockDB } = require('./db');

const app = express();
app.use(cors());
app.use(express.json());

const JWT_SECRET = process.env.JWT_SECRET || 'Base50_Tulancingo_Secret_2026!';

// Soporta hashes $2a$, $2b$ y $2y$ (generados por PHP)
async function verificarPassword(passwordPlano, hashGuardado) {
    if (!hashGuardado) return false;
    if (hashGuardado.startsWith('$2')) {
        const hashNormalizado = hashGuardado.replace(/^\$2y\$/, '$2a$');
        return await bcrypt.compare(passwordPlano, hashNormalizado);
    }
    return passwordPlano === hashGuardado;
}

function verificarToken(req, res, next) {
    const authHeader = req.headers['authorization'];
    const token = authHeader && authHeader.split(' ')[1];
    if (!token) return res.status(401).json({ mensaje: 'Token requerido' });

    jwt.verify(token, JWT_SECRET, (err, user) => {
        if (err) return res.status(403).json({ mensaje: 'Token inválido o expirado' });
        req.user = user;
        next();
    });
}

// 0. ESTADO DEL SERVIDOR Y PRUEBA DE CONEXIÓN A AZURE
app.get('/api/status', async (req, res) => {
    let estadoDb = 'Local Memoria';
    if (process.env.USE_AZURE_SQL === 'true') {
        try {
            const pool = await getPool();
            await pool.request().query('SELECT 1 AS ok');
            estadoDb = 'Azure SQL Conectado (AdminTaxiDB)';
        } catch (err) {
            estadoDb = `Error Azure SQL: ${err.message}`;
        }
    }

    res.json({
        estado: 'OK',
        sistema: 'Radio Taxi Base 50 API',
        modoBaseDatos: estadoDb,
        horaUTC: new Date().toISOString()
    });
});

// 1. AUTENTICACIÓN (M-01)
app.post('/api/auth/login', async (req, res) => {
    const { usuario, password } = req.body;
    if (!usuario || !password) {
        return res.status(400).json({ mensaje: 'Usuario y contraseña requeridos' });
    }

    try {
        const pool = await getPool();

        if (pool) {
            const result = await pool.request()
                .input('NombreUsuario', sql.NVarChar, usuario)
                .query(`
                    SELECT u.*, c.IdConductor, c.Nombre AS NombreConductor, a.NumeroUnidad,
                           cl.IdCliente, cl.Nombre AS NombreCliente
                    FROM Usuarios u
                    LEFT JOIN Conductores c ON u.IdUsuario = c.IdUsuario
                    LEFT JOIN Automoviles a ON c.IdAutomovil = a.IdAutomovil
                    LEFT JOIN Clientes cl ON u.IdUsuario = cl.IdUsuario
                    WHERE u.NombreUsuario = @NombreUsuario AND u.Activo = 1
                `);

            const user = result.recordset[0];
            if (!user) return res.status(401).json({ mensaje: 'Usuario o contraseña incorrectos' });

            if (user.BloqueadoHasta && new Date(user.BloqueadoHasta) > new Date()) {
                return res.status(403).json({ mensaje: 'Cuenta bloqueada temporalmente por 3 intentos fallidos' });
            }

            const passwordValido = await verificarPassword(password, user.PasswordHash);

            if (!passwordValido) {
                const intentos = (user.IntentosFallidos || 0) + 1;
                const bloqueo = intentos >= 3 ? new Date(Date.now() + 5 * 60000) : null;
                await pool.request()
                    .input('IdUsuario', sql.Int, user.IdUsuario)
                    .input('Intentos', sql.Int, intentos >= 3 ? 0 : intentos)
                    .input('BloqueadoHasta', sql.DateTime2, bloqueo)
                    .query('UPDATE Usuarios SET IntentosFallidos = @Intentos, BloqueadoHasta = @BloqueadoHasta WHERE IdUsuario = @IdUsuario');

                return res.status(401).json({
                    mensaje: intentos >= 3
                        ? 'Acceso bloqueado 5 minutos por 3 intentos fallidos'
                        : `Credenciales inválidas (Intento ${intentos}/3)`
                });
            }

            await pool.request()
                .input('IdUsuario', sql.Int, user.IdUsuario)
                .query('UPDATE Usuarios SET IntentosFallidos = 0, BloqueadoHasta = NULL WHERE IdUsuario = @IdUsuario');

            const nombreMostrar = user.NombreConductor || user.NombreCliente || user.NombreUsuario;
            const payload = {
                idUsuario: user.IdUsuario,
                idConductor: user.IdConductor || null,
                idCliente: user.IdCliente || null,
                rol: user.Rol,
                nombre: nombreMostrar
            };
            const token = jwt.sign(payload, JWT_SECRET, { expiresIn: '12h' });

            return res.json({
                token,
                rol: user.Rol,
                nombre: nombreMostrar,
                mensaje: 'Inicio de sesión exitoso'
            });
        } else {
            const user = mockDB.usuarios.find(u => u.NombreUsuario.toLowerCase() === usuario.toLowerCase());
            if (!user) return res.status(401).json({ mensaje: 'Usuario o contraseña incorrectos' });

            if (user.BloqueadoHasta && new Date(user.BloqueadoHasta) > new Date()) {
                return res.status(403).json({ mensaje: 'Cuenta bloqueada temporalmente por 3 intentos fallidos' });
            }

            if (user.Password !== password) {
                user.IntentosFallidos += 1;
                if (user.IntentosFallidos >= 3) {
                    user.BloqueadoHasta = new Date(Date.now() + 5 * 60000);
                    user.IntentosFallidos = 0;
                    return res.status(403).json({ mensaje: 'Acceso bloqueado 5 minutos por 3 intentos fallidos' });
                }
                return res.status(401).json({ mensaje: `Credenciales inválidas (Intento ${user.IntentosFallidos}/3)` });
            }

            user.IntentosFallidos = 0;
            user.BloqueadoHasta = null;

            const payload = {
                idUsuario: user.IdUsuario,
                idConductor: user.IdConductor || null,
                idCliente: user.IdCliente || null,
                rol: user.Rol,
                nombre: user.Nombre
            };
            const token = jwt.sign(payload, JWT_SECRET, { expiresIn: '12h' });

            return res.json({
                token,
                rol: user.Rol,
                nombre: user.Nombre,
                mensaje: 'Inicio de sesión exitoso'
            });
        }
    } catch (error) {
        console.error('Error en login:', error);
        res.status(500).json({ mensaje: 'Error interno del servidor' });
    }
});

// 2. ENDPOINTS DEL CONDUCTOR (M-02, M-03, M-05, M-06)
app.get('/api/chofer/rol-salida', verificarToken, async (req, res) => {
    try {
        const pool = await getPool();
        if (pool && req.user.idConductor) {
            const result = await pool.request()
                .input('IdConductor', sql.Int, req.user.idConductor)
                .query(`
                    SELECT TOP 1 r.Posicion, a.NumeroUnidad, c.Estado
                    FROM RolSalida r
                    INNER JOIN Conductores c ON r.IdConductor = c.IdConductor
                    LEFT JOIN Automoviles a ON c.IdAutomovil = a.IdAutomovil
                    WHERE r.IdConductor = @IdConductor AND r.HoraSalida IS NULL
                    ORDER BY r.IdRolSalida DESC
                `);
            const row = result.recordset[0];
            return res.json({
                posicion: row ? row.Posicion : 1,
                unidad: row ? row.NumeroUnidad : 'Sin unidad',
                estado: row ? row.Estado : 'Disponible'
            });
        }

        const chofer = mockDB.usuarios.find(u => u.IdUsuario === req.user.idUsuario);
        res.json({
            posicion: chofer?.PosicionRol || 2,
            unidad: chofer?.Unidad || 'Unidad 05',
            estado: 'Disponible'
        });
    } catch (error) {
        res.status(500).json({ mensaje: 'Error al consultar rol de salida' });
    }
});

app.get('/api/chofer/servicio-activo', verificarToken, async (req, res) => {
    try {
        const pool = await getPool();
        if (pool && req.user.idConductor) {
            const result = await pool.request()
                .input('IdConductor', sql.Int, req.user.idConductor)
                .query(`
                    SELECT TOP 1 s.IdServicio AS id, s.Direccion AS direccion,
                           ISNULL(s.Referencia, '') AS referencia,
                           ISNULL(s.TelefonoContacto, '') AS telefono,
                           s.Estado AS estado,
                           CONVERT(VARCHAR(16), s.FechaCreacion, 120) AS fecha,
                           a.NumeroUnidad AS unidad, c.Nombre AS conductor
                    FROM Servicios s
                    LEFT JOIN Automoviles a ON s.IdAutomovil = a.IdAutomovil
                    LEFT JOIN Conductores c ON s.IdConductor = c.IdConductor
                    WHERE s.IdConductor = @IdConductor AND s.Estado IN ('Asignado', 'EnCamino')
                    ORDER BY s.IdServicio DESC
                `);
            return res.json(result.recordset[0] || null);
        }

        const activo = mockDB.servicios.find(
            s => s.IdConductor === req.user.idConductor && (s.Estado === 'Asignado' || s.Estado === 'EnCamino')
        );
        if (!activo) return res.json(null);

        res.json({
            id: activo.IdServicio,
            direccion: activo.Direccion,
            referencia: activo.Referencia || '',
            telefono: activo.TelefonoContacto || '',
            estado: activo.Estado,
            fecha: activo.FechaCreacion,
            unidad: activo.UnidadAsignada,
            conductor: activo.NombreConductor
        });
    } catch (error) {
        res.status(500).json({ mensaje: 'Error al obtener servicio activo' });
    }
});

app.get('/api/chofer/historial', verificarToken, async (req, res) => {
    try {
        const pool = await getPool();
        if (pool && req.user.idConductor) {
            const result = await pool.request()
                .input('IdConductor', sql.Int, req.user.idConductor)
                .query(`
                    SELECT TOP 10 IdServicio AS id, Direccion AS direccion,
                           ISNULL(Referencia, '') AS referencia,
                           ISNULL(TelefonoContacto, '') AS telefono,
                           Estado AS estado,
                           CONVERT(VARCHAR(16), FechaCreacion, 120) AS fecha
                    FROM Servicios
                    WHERE IdConductor = @IdConductor AND Estado IN ('Completado', 'Cancelado', 'Reasignado')
                    ORDER BY IdServicio DESC
                `);
            return res.json(result.recordset);
        }

        const historial = mockDB.servicios
            .filter(s => s.IdConductor === req.user.idConductor && ['Completado', 'Cancelado', 'Reasignado'].includes(s.Estado))
            .map(s => ({
                id: s.IdServicio,
                direccion: s.Direccion,
                referencia: s.Referencia || '',
                telefono: s.TelefonoContacto || '',
                estado: s.Estado,
                fecha: s.FechaCreacion
            }));
        res.json(historial);
    } catch (error) {
        res.status(500).json({ mensaje: 'Error al obtener historial' });
    }
});

app.put('/api/chofer/servicio/:id/estado', verificarToken, async (req, res) => {
    const idServicio = parseInt(req.params.id);
    const { estado } = req.body;

    try {
        const pool = await getPool();
        if (pool) {
            await pool.request()
                .input('IdServicio', sql.Int, idServicio)
                .input('Estado', sql.NVarChar, estado)
                .query(`
                    UPDATE Servicios
                    SET Estado = @Estado,
                        FechaCompletado = CASE WHEN @Estado = 'Completado' THEN SYSUTCDATETIME() ELSE FechaCompletado END
                    WHERE IdServicio = @IdServicio
                `);
            return res.json({ mensaje: `Servicio actualizado a ${estado}` });
        }

        const srv = mockDB.servicios.find(s => s.IdServicio === idServicio);
        if (!srv) return res.status(404).json({ mensaje: 'Servicio no encontrado' });

        srv.Estado = estado;
        res.json({ mensaje: `Servicio actualizado a ${estado}` });
    } catch (error) {
        res.status(500).json({ mensaje: 'Error al actualizar estado del servicio' });
    }
});

app.post('/api/chofer/incidencia', verificarToken, async (req, res) => {
    const { tipo, descripcion } = req.body;

    try {
        const pool = await getPool();
        if (pool && req.user.idConductor) {
            await pool.request()
                .input('IdConductor', sql.Int, req.user.idConductor)
                .input('Tipo', sql.NVarChar, tipo)
                .input('Descripcion', sql.NVarChar, descripcion)
                .query('INSERT INTO Incidencias (IdConductor, Tipo, Descripcion) VALUES (@IdConductor, @Tipo, @Descripcion)');

            if (tipo === 'Averia') {
                await pool.request()
                    .input('IdConductor', sql.Int, req.user.idConductor)
                    .query("UPDATE Conductores SET Estado = 'Averiado' WHERE IdConductor = @IdConductor");
            }
            return res.json({ mensaje: 'Incidencia registrada correctamente' });
        }

        mockDB.incidencias.push({
            IdIncidencia: mockDB.incidencias.length + 1,
            IdConductor: req.user.idConductor,
            Tipo: tipo,
            Descripcion: descripcion,
            Fecha: new Date().toISOString()
        });
        res.json({ mensaje: 'Incidencia registrada correctamente' });
    } catch (error) {
        res.status(500).json({ mensaje: 'Error al registrar incidencia' });
    }
});

app.post('/api/chofer/ubicacion', verificarToken, async (req, res) => {
    const { latitud, longitud } = req.body;

    try {
        const pool = await getPool();
        if (pool && req.user.idConductor) {
            await pool.request()
                .input('IdConductor', sql.Int, req.user.idConductor)
                .input('Lat', sql.Decimal(10, 7), latitud)
                .input('Lng', sql.Decimal(10, 7), longitud)
                .query(`
                    UPDATE a
                    SET a.Latitud = @Lat, a.Longitud = @Lng, a.UltimaUbicacion = SYSUTCDATETIME()
                    FROM Automoviles a
                    INNER JOIN Conductores c ON a.IdAutomovil = c.IdAutomovil
                    WHERE c.IdConductor = @IdConductor
                `);
        } else {
            const chofer = mockDB.usuarios.find(u => u.IdUsuario === req.user.idUsuario);
            if (chofer) {
                chofer.Latitud = latitud;
                chofer.Longitud = longitud;
            }
        }
        res.status(200).json({ ok: true });
    } catch (error) {
        res.status(500).json({ mensaje: 'Error al guardar ubicación' });
    }
});

app.post('/api/chofer/push-token', verificarToken, async (req, res) => {
    const { fcmToken } = req.body;

    try {
        const pool = await getPool();
        if (pool) {
            await pool.request()
                .input('IdUsuario', sql.Int, req.user.idUsuario)
                .input('FcmToken', sql.NVarChar, fcmToken)
                .query('UPDATE Usuarios SET FcmToken = @FcmToken WHERE IdUsuario = @IdUsuario');
        } else {
            const user = mockDB.usuarios.find(u => u.IdUsuario === req.user.idUsuario);
            if (user) user.FcmToken = fcmToken;
        }
        res.status(200).json({ ok: true });
    } catch (error) {
        res.status(500).json({ mensaje: 'Error al registrar token push' });
    }
});

// 3. ENDPOINTS DEL CLIENTE (M-04)
app.post('/api/cliente/solicitar-taxi', verificarToken, async (req, res) => {
    const { direccion, referencia, telefono } = req.body;

    try {
        const pool = await getPool();
        if (pool) {
            const turnoRes = await pool.request().query('SELECT TOP 1 IdTurno FROM Turnos WHERE FechaCierre IS NULL ORDER BY IdTurno DESC');
            const idTurno = turnoRes.recordset[0]?.IdTurno || 1;

            const choferRes = await pool.request().query("SELECT TOP 1 IdConductor, IdAutomovil FROM Conductores WHERE Estado = 'Disponible' AND Activo = 1");
            const chofer = choferRes.recordset[0];

            await pool.request()
                .input('IdTurno', sql.Int, idTurno)
                .input('IdCliente', sql.Int, req.user.idCliente || null)
                .input('IdConductor', sql.Int, chofer ? chofer.IdConductor : null)
                .input('IdAutomovil', sql.Int, chofer ? chofer.IdAutomovil : null)
                .input('Direccion', sql.NVarChar, direccion)
                .input('Referencia', sql.NVarChar, referencia)
                .input('Telefono', sql.NVarChar, telefono)
                .input('Estado', sql.NVarChar, chofer ? 'Asignado' : 'Pendiente')
                .query(`
                    INSERT INTO Servicios (IdTurno, IdCliente, IdConductor, IdAutomovil, Origen, Direccion, Referencia, TelefonoContacto, Estado, FechaAsignacion)
                    VALUES (@IdTurno, @IdCliente, @IdConductor, @IdAutomovil, 'AppCliente', @Direccion, @Referencia, @Telefono, @Estado,
                            CASE WHEN @IdConductor IS NOT NULL THEN SYSUTCDATETIME() ELSE NULL END)
                `);

            return res.json({ mensaje: 'Solicitud recibida. Unidad asignada en breve.' });
        }

        const nuevoId = mockDB.servicios.length + 101;
        mockDB.servicios.push({
            IdServicio: nuevoId,
            IdConductor: 1,
            IdCliente: req.user.idCliente || 1,
            Origen: 'AppCliente',
            Direccion: direccion,
            Referencia: referencia,
            TelefonoContacto: telefono,
            Estado: 'Asignado',
            UnidadAsignada: 'Unidad 05',
            NombreConductor: 'Juan Pérez',
            FechaCreacion: new Date().toISOString()
        });

        res.json({ mensaje: 'Solicitud enviada y asignada a Unidad 05' });
    } catch (error) {
        console.error(error);
        res.status(500).json({ mensaje: 'Error al solicitar taxi' });
    }
});

app.get('/api/cliente/solicitud-activa', verificarToken, async (req, res) => {
    try {
        const pool = await getPool();
        if (pool && req.user.idCliente) {
            const result = await pool.request()
                .input('IdCliente', sql.Int, req.user.idCliente)
                .query(`
                    SELECT TOP 1 s.IdServicio AS id, s.Direccion AS direccion,
                           ISNULL(s.Referencia, '') AS referencia,
                           ISNULL(s.TelefonoContacto, '') AS telefono,
                           s.Estado AS estado,
                           a.NumeroUnidad AS unidad, c.Nombre AS conductor
                    FROM Servicios s
                    LEFT JOIN Automoviles a ON s.IdAutomovil = a.IdAutomovil
                    LEFT JOIN Conductores c ON s.IdConductor = c.IdConductor
                    WHERE s.IdCliente = @IdCliente AND s.Estado IN ('Pendiente', 'Asignado', 'EnCamino')
                    ORDER BY s.IdServicio DESC
                `);
            return res.json(result.recordset[0] || null);
        }

        const sol = [...mockDB.servicios].reverse().find(
            s => s.IdCliente === (req.user.idCliente || 1) && ['Pendiente', 'Asignado', 'EnCamino'].includes(s.Estado)
        );
        if (!sol) return res.json(null);

        res.json({
            id: sol.IdServicio,
            direccion: sol.Direccion,
            referencia: sol.Referencia || '',
            telefono: sol.TelefonoContacto || '',
            estado: sol.Estado,
            unidad: sol.UnidadAsignada,
            conductor: sol.NombreConductor
        });
    } catch (error) {
        res.status(500).json({ mensaje: 'Error al consultar solicitud' });
    }
});

const PORT = process.env.PORT || 3000;
app.listen(PORT, '0.0.0.0', () => {
    console.log(`=================================================`);
    console.log(`Servidor Radio Taxi Base 50 activo en puerto ${PORT}`);
    console.log(`=================================================`);
});