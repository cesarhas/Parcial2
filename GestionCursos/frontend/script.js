// Ruta relativa desde frontend/ hacia backend/api.php
const API_URL = '../backend/api.php?recurso=';
let token = localStorage.getItem('token_cursos') || '';

if (token) mostrarPanel();

async function peticion(recurso, metodo = 'GET', datos = null, id = null) {
    const url = id ? `${API_URL}${recurso}&id=${id}` : `${API_URL}${recurso}`;
    const opciones = {
        method: metodo,
        headers: {
            'Content-Type': 'application/json',
            'Authorization': `Bearer ${token}`
        }
    };
    if (datos) opciones.body = JSON.stringify(datos);

    const respuesta = await fetch(url, opciones);
    const json = await respuesta.json();

    if (!respuesta.ok) {
        alert(json.error || 'Ocurrió un error');
        if (respuesta.status === 401) cerrarSesion();
        throw new Error(json.error);
    }
    return json;
}

async function iniciarSesion() {
    const usuario = document.getElementById('usuario').value;
    const clave = document.getElementById('clave').value;
    try {
        const res = await fetch(`${API_URL}login`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ usuario, clave })
        });
        const data = await res.json();
        if (!res.ok) return alert(data.error);

        token = data.token;
        localStorage.setItem('token_cursos', token);
        mostrarPanel();
    } catch (err) {
        alert('Error al conectar con el servidor PHP');
    }
}

function cerrarSesion() {
    localStorage.removeItem('token_cursos');
    token = '';
    document.getElementById('vista-login').classList.remove('hidden');
    document.getElementById('vista-panel').classList.add('hidden');
}

function mostrarPanel() {
    document.getElementById('vista-login').classList.add('hidden');
    document.getElementById('vista-panel').classList.remove('hidden');
    cargarTodo();
}

function cambiarTab(nombre, boton) {
    document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
    document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
    document.getElementById(`tab-${nombre}`).classList.remove('hidden');
    boton.classList.add('active');
}

async function cargarTodo() {
    const [cursos, estudiantes, inscripciones] = await Promise.all([
        peticion('cursos'),
        peticion('estudiantes'),
        peticion('inscripciones')
    ]);

    // Llenar selectores
    document.getElementById('sel-curso').innerHTML = cursos.map(c =>
        `<option value="${c.curso_id}">${c.nombre}</option>`).join('');
    document.getElementById('sel-estudiante').innerHTML = estudiantes.map(e =>
        `<option value="${e.estudiante_id}">${e.nombre} ${e.apellido}</option>`).join('');

    // Tabla Cursos
    document.getElementById('lista-cursos').innerHTML = cursos.map(c => `
        <tr>
            <td>${c.curso_id}</td><td>${c.nombre}</td><td>${c.descripcion || '-'}</td>
            <td>${c.fecha_inicio}</td><td>${c.fecha_fin}</td>
            <td><button class="btn-eliminar" onclick="eliminar('cursos', ${c.curso_id})">Eliminar</button></td>
        </tr>`).join('');

    // Tabla Estudiantes
    document.getElementById('lista-estudiantes').innerHTML = estudiantes.map(e => `
        <tr>
            <td>${e.estudiante_id}</td><td>${e.nombre} ${e.apellido}</td>
            <td>${e.email}</td><td>${e.fecha_nacimiento}</td>
            <td><button class="btn-eliminar" onclick="eliminar('estudiantes', ${e.estudiante_id})">Eliminar</button></td>
        </tr>`).join('');

    // Tabla Inscripciones
    document.getElementById('lista-inscripciones').innerHTML = inscripciones.map(i => `
        <tr>
            <td>${i.inscripcion_id}</td><td>${i.curso}</td><td>${i.estudiante}</td>
            <td>${i.email}</td><td>${i.fecha_inscripcion}</td>
            <td><button class="btn-eliminar" onclick="eliminar('inscripciones', ${i.inscripcion_id})">Cancelar</button></td>
        </tr>`).join('');
}

async function registrarCurso() {
    await peticion('cursos', 'POST', {
        nombre: document.getElementById('c-nombre').value,
        descripcion: document.getElementById('c-desc').value,
        fecha_inicio: document.getElementById('c-inicio').value,
        fecha_fin: document.getElementById('c-fin').value
    });
    cargarTodo();
}

async function registrarEstudiante() {
    await peticion('estudiantes', 'POST', {
        nombre: document.getElementById('e-nombre').value,
        apellido: document.getElementById('e-apellido').value,
        email: document.getElementById('e-email').value,
        fecha_nacimiento: document.getElementById('e-nac').value
    });
    cargarTodo();
}

async function registrarInscripcion() {
    await peticion('inscripciones', 'POST', {
        curso_id: document.getElementById('sel-curso').value,
        estudiante_id: document.getElementById('sel-estudiante').value
    });
    cargarTodo();
}

async function eliminar(recurso, id) {
    if (!confirm('¿Estás seguro de eliminar este registro?')) return;
    await peticion(recurso, 'DELETE', null, id);
    cargarTodo();
}
