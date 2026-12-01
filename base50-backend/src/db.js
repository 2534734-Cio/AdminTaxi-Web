const sql = require('mssql');
require('dotenv').config();

const sqlConfig = {
    user: process.env.DB_USER,
    password: process.env.DB_PASSWORD,
    database: process.env.DB_DATABASE || 'AdminTaxiDB',
    server: process.env.DB_SERVER || 'admintaxi-fabricio.database.windows.net',
    port: 1433,
    connectionTimeout: 60000, // 60s para permitir que Azure despierte si estaba pausada
    requestTimeout: 60000,
    pool: {
        max: 5,
        min: 0, // Permite cerrar conexiones inactivas y ahorrar cuota gratuita
        idleTimeoutMillis: 30000
    },
    options: {
        encrypt: true,
        trustServerCertificate: false
    }
};

let poolPromise = null;

async function getPool() {
    if (process.env.USE_AZURE_SQL !== 'true') return null;
    if (!poolPromise) {
        poolPromise = sql.connect(sqlConfig).catch(err => {
            poolPromise = null; // Si falla al despertar, reinicia el intento en la siguiente petición
            throw err;
        });
    }
    return poolPromise;
}

const mockDB = {
    usuarios: [
        {
            IdUsuario: 1,
            NombreUsuario: 'admin1',
            Password: '123',
            Rol: 'Administrador',
            Nombre: 'Administrador Base 50',
            IntentosFallidos: 0,
            BloqueadoHasta: null,
            FcmToken: null
        },
        {
            IdUsuario: 2,
            IdConductor: 1,
            NombreUsuario: 'chofer1',
            Password: '123',
            Rol: 'Conductor',
            Nombre: 'Juan Pérez (Unidad 05)',
            Unidad: 'Unidad 05',
            PosicionRol: 2,
            IntentosFallidos: 0,
            BloqueadoHasta: null,
            FcmToken: null,
            Latitud: 20.0833,
            Longitud: -98.3667
        },
        {
            IdUsuario: 3,
            IdCliente: 1,
            NombreUsuario: 'cliente1',
            Password: '123',
            Rol: 'Cliente',
            Nombre: 'María López',
            Telefono: '7751234567',
            IntentosFallidos: 0,
            BloqueadoHasta: null,
            FcmToken: null
        }
    ],
    servicios: [
        {
            IdServicio: 101,
            IdConductor: 1,
            IdCliente: 1,
            Origen: 'Base',
            Direccion: 'Av. Juárez #210, Centro, Tulancingo',
            Referencia: 'Frente a la farmacia, portón negro',
            TelefonoContacto: '7759876543',
            Estado: 'Asignado',
            UnidadAsignada: 'Unidad 05',
            NombreConductor: 'Juan Pérez',
            FechaCreacion: new Date().toISOString()
        }
    ],
    incidencias: []
};

module.exports = { sql, getPool, mockDB };