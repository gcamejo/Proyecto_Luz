import React from 'react'
import { Link } from 'react-router-dom'
import '../Styles/Inicio.css'

const Inicio = () => {
  return (
    <div className="inicio-page">
      <section className="inicio-hero">
        <div className="inicio-hero-content">
          <p className="inicio-eyebrow">Bienestar · encuentros · luz</p>
          <h1>Un toque de Luz para cada momento.</h1>
          <p className="inicio-intro">
            Dos maneras de conectar: prácticas para volver a vos y luz para acompañar tus encuentros.
          </p>
        </div>
      </section>

      <section className="inicio-propuestas" aria-labelledby="propuestas-title">
        <div className="inicio-section-heading">
          <p className="inicio-eyebrow">Elegí tu camino</p>
          <h2 id="propuestas-title">Una misma luz, dos propuestas</h2>
        </div>
        <div className="inicio-propuestas-grid">
          <article className="inicio-propuesta inicio-propuesta-bienestar">
            <p className="inicio-propuesta-number">01 / Bienestar</p>
            <h3>Yoga y bienestar</h3>
            <p>Un espacio para respirar, moverte y hacer una pausa.</p>
            <Link className="inicio-propuesta-link" to="/comenzar-yoga">Explorar yoga y bienestar <span aria-hidden="true">→</span></Link>
          </article>
          <article className="inicio-propuesta inicio-propuesta-led">
            <p className="inicio-propuesta-number">02 / Eventos</p>
            <h3>Muebles LED para eventos</h3>
            <p>Una propuesta luminosa para acompañar tus encuentros.</p>
            <Link className="inicio-propuesta-link" to="/muebles-led">Explorar muebles LED <span aria-hidden="true">→</span></Link>
          </article>
        </div>
      </section>

      <section className="inicio-practicas" aria-labelledby="practicas-title">
        <div className="inicio-section-heading">
          <p className="inicio-eyebrow">Encontrá tu momento</p>
          <h2 id="practicas-title">Prácticas para sentirte bien</h2>
          <p>Explorá propuestas que invitan a bajar el ritmo y conectar con el presente.</p>
        </div>

        <div className="inicio-actividades">
          <article className="inicio-actividad">
            <div className="inicio-actividad-imagen">
              <img src="/img/ActiYoga.jpg" alt="" />
              <h3>Yoga</h3>
            </div>
            <p>Encuentra el equilibrio perfecto entre cuerpo, mente y espíritu.</p>
          </article>
          <article className="inicio-actividad">
            <div className="inicio-actividad-imagen">
              <img src="/img/Constelaciones4.jpg" alt="" />
              <h3>Constelaciones</h3>
            </div>
            <p>Un espacio de escucha para mirar tus vínculos desde otra perspectiva.</p>
          </article>
          <article className="inicio-actividad">
            <div className="inicio-actividad-imagen">
              <img src="/img/CuencoAgua.png" alt="" />
              <h3>Sonido y pausa</h3>
            </div>
            <p>Regalate un momento de quietud y atención plena.</p>
          </article>
          <article className="inicio-actividad">
            <div className="inicio-actividad-imagen">
              <img src="/img/Cuencoterapia4.jpg" alt="" />
              <h3>Cuencoterapia</h3>
            </div>
            <p>Dejá que el sonido acompañe un descanso profundo y reparador.</p>
          </article>
        </div>
        <Link className="inicio-more-link" to="/actividades">Ver todas las actividades <span aria-hidden="true">→</span></Link>
      </section>

      <section className="inicio-cierre">
        <p className="inicio-eyebrow">Tu próximo paso</p>
        <h2>Hacé lugar para sentirte mejor.</h2>
        <Link className="inicio-button inicio-button-primary" to="/actividades">Elegí una actividad</Link>
        <p className="inicio-login-prompt">¿Ya sos parte? <Link to="/login">Ingresá a tu cuenta</Link></p>
      </section>
    </div>
  )
}

export default Inicio