import React from 'react'
import { Link } from 'react-router-dom'
import WhatsAppLink from '../components/WhatsAppLink'
import '../Styles/MueblesLed.css'

const MueblesLed = () => (
  <div className="led-page">
    <section className="led-hero" aria-labelledby="led-title">
      <div className="led-hero-copy">
        <p className="led-eyebrow">Un toque de Luz / Eventos</p>
        <h1 id="led-title">La luz también se encuentra.</h1>
        <p className="led-hero-intro">Muebles LED para eventos: una propuesta para crear atmósferas y darles otro brillo a tus encuentros.</p>
        <div className="led-actions">
          <a className="led-button led-button-primary" href="#catalogo-led">Explorar el catálogo <span aria-hidden="true">↗</span></a>
          <WhatsAppLink
            className="led-button led-button-outline"
            message="Hola, quisiera consultar por los muebles LED para eventos."
            label="Consultar por WhatsApp"
            ariaLabel="Consultar por WhatsApp sobre muebles LED para eventos"
          />
        </div>
      </div>
      <div className="led-hero-art" aria-hidden="true">
        <div className="led-art-orbit led-art-orbit-one" />
        <div className="led-art-orbit led-art-orbit-two" />
        <span>LUZ / ENCUENTRO</span>
      </div>
      <p className="led-hero-note">Una luz para compartir <span aria-hidden="true">✳</span></p>
    </section>

    <section className="led-catalog" id="catalogo-led" aria-labelledby="led-catalog-title">
      <div className="led-section-heading">
        <div>
          <p className="led-eyebrow">01 / La propuesta</p>
          <h2 id="led-catalog-title">Catálogo de muebles LED</h2>
        </div>
        <p>La luz transforma la manera de vivir un espacio. Explorá la propuesta y contanos qué imaginás para tu evento.</p>
      </div>
      <div className="led-catalog-placeholder">
        <div className="led-catalog-graphic" aria-hidden="true"><span>LUZ</span></div>
        <div className="led-catalog-copy">
          <p className="led-eyebrow">Catálogo / Consultas</p>
          <h3>Cada encuentro tiene su propia luz.</h3>
          <p>Por ahora no contamos con imágenes ni detalles de piezas para mostrar aquí. Consultanos por el catálogo y las posibilidades para tu evento.</p>
          <p>Las opciones y su disponibilidad se confirman en cada consulta.</p>
          <WhatsAppLink
            className="led-text-link"
            message="Hola, quisiera consultar por el catálogo de muebles LED para eventos."
            label="Consultar por el catálogo"
            ariaLabel="Consultar por WhatsApp sobre el catálogo de muebles LED"
          />
        </div>
      </div>
    </section>

    <section className="led-uses" aria-labelledby="led-uses-title">
      <div className="led-section-heading">
        <div>
          <p className="led-eyebrow">02 / Inspiración</p>
          <h2 id="led-uses-title">Una luz, muchos encuentros</h2>
        </div>
        <p>Ideas para imaginar cómo la luz puede acompañar distintos momentos.</p>
      </div>
      <div className="led-uses-grid">
        <article><span>01</span><h3>Celebraciones</h3><p>Un detalle luminoso para acompañar momentos especiales.</p></article>
        <article><span>02</span><h3>Eventos de marca</h3><p>Una atmósfera para recibir, compartir y conectar.</p></article>
        <article><span>03</span><h3>Encuentros</h3><p>Luz para crear un clima propio, en cada ocasión.</p></article>
      </div>
    </section>

    <section className="led-close">
      <p className="led-eyebrow">Hablemos de tu idea</p>
      <h2>Imaginemos tu próximo encuentro.</h2>
      <p>Contanos qué estás organizando y consultá las posibilidades para tu evento.</p>
      <div className="led-actions">
        <WhatsAppLink
          className="led-button led-button-primary"
          message="Hola, quisiera consultar por los muebles LED para mi evento."
          label="Consultar por WhatsApp"
          ariaLabel="Consultar por WhatsApp sobre muebles LED para mi evento"
        />
        <Link className="led-back" to="/">Volver al inicio <span aria-hidden="true">↗</span></Link>
      </div>
    </section>
  </div>
)

export default MueblesLed
