import React, { useEffect } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useSelector } from 'react-redux'
import { BsClock, BsFlower1 } from 'react-icons/bs'
import useSWR from 'swr'
import fetcher from '../api/fetcher'
import WhatsAppLink from '../components/WhatsAppLink'
import MonthlyClassCard from '../components/MonthlyClassCard'
import { yogaPageContent as content } from '../content/yogaPageContent'
import { cycleRegistrationFlow } from '../utils/cycleRegistrationFlow'
import '../Styles/YogaProgram.css'
import '../Styles/TerapiasButton.css'

const YogaProgram = () => {
  const { token } = useSelector(state => state.token)
  const { data, error, isLoading } = useSWR('api/public/yoga/cycles', fetcher)
  const cycles = data?.cycles || []
  const actionTarget = token ? '/reservarCiclo' : '/cargarFicha?redirect=%2FreservarCiclo'
  const { hash, key } = useLocation()

  useEffect(() => {
    if (hash === '#horarios') document.getElementById('horarios')?.scrollIntoView({ behavior: 'smooth' })
  }, [hash, key])

  return (
    <div className="yoga-program">
      <section className="yoga-program-hero">
        <div className="yoga-program-hero-content">
          <p className="yoga-program-eyebrow">{content.eyebrow}</p>
          <h1>{content.title}</h1>
          <p className="yoga-program-intro">{content.introduction}</p>
          <div className="yoga-program-actions">
            <Link className="yoga-program-button yoga-program-button-primary" to={actionTarget}>
              {token ? content.primaryActionBooking : content.primaryActionRegister}
            </Link>
            <Link className="yoga-program-button yoga-program-button-schedule" to="#horarios"><BsClock aria-hidden="true" />Ver horarios</Link>
            <WhatsAppLink
              className="yoga-program-whatsapp"
              activityName="Yoga"
              message={content.whatsappMessage}
              label={content.whatsappLabel}
              ariaLabel="Consultar por WhatsApp sobre las clases de Yoga"
            />
          </div>
        </div>
        <Link className="yoga-program-back" to="/">{content.backHome}</Link>
        <nav className='yoga-program-legal-links' aria-label='Información legal'>
          <Link to='/privacidad'>Política de Privacidad</Link>
          <Link to='/terminos'>Términos y Condiciones</Link>
        </nav>
      </section>

      <section className="yoga-program-about" aria-labelledby="yoga-about-title">
        <div className="yoga-program-about-copy">
          <p className="yoga-program-section-eyebrow">{content.aboutEyebrow}</p>
          <h2 id="yoga-about-title">{content.aboutTitle}</h2>
          <p>{content.aboutBody}</p>
        </div>
        <div className="yoga-program-how">
          <h2>{content.howTitle}</h2>
          <ol>
            {content.howSteps.map((step, index) => (
              <li key={step.title}>
                <span className="yoga-program-step-number">0{index + 1}</span>
                <div><h3>{step.title}</h3><p>{step.body}</p></div>
              </li>
            ))}
          </ol>
        </div>
      </section>

      <section id="horarios" className="yoga-program-cycles" aria-labelledby="yoga-cycles-title">
        <header className="yoga-program-cycles-heading">
          <div>
            <p className="yoga-program-section-eyebrow">{content.cyclesEyebrow}</p>
            <h2 id="yoga-cycles-title">{content.cyclesTitle}</h2>
          </div>
          {isLoading && <p className="yoga-program-status" role="status">{content.cyclesLoading}</p>}
        </header>

        {error && <p className="yoga-program-message yoga-program-message-error" role="alert">{content.cyclesError}</p>}
        {!isLoading && !error && cycles.length === 0 && (
          <div className="yoga-program-empty">
            <h3>{content.cyclesEmpty}</h3>
            <p>{content.cyclesEmptyDetail}</p>
          </div>
        )}

        <div className="monthly-card-list">
          {cycles.map(cycle => {
            const flow = cycleRegistrationFlow(cycle.id)
            return <MonthlyClassCard key={cycle.id} cycle={cycle} to={token ? flow.bookingPath : flow.registerPath} actionLabel={token ? 'Elegir clases' : 'Registrarme para reservar'} />
          })}
        </div>
      </section>

      <section className="yoga-practicas" aria-labelledby="practicas-title">
        <div className="yoga-practicas-heading">
          <p className="yoga-program-section-eyebrow">Encontrá tu momento</p>
          <h2 id="practicas-title">Más prácticas para sentirte bien</h2>
          <p>Explorá propuestas que invitan a bajar el ritmo y conectar con el presente.</p>
        </div>
        <div className="yoga-practicas-grid">
          <article className="yoga-practica">
            <img src="/imagenes-sitio/yoga/Constelaciones4.jpg" alt="" />
            <div><h3>Constelaciones</h3><p>Un espacio de escucha para mirar tus vínculos desde otra perspectiva.</p></div>
          </article>
          <article className="yoga-practica">
            <img src="/imagenes-sitio/yoga/CuencoAgua.png" alt="" />
            <div><h3>Sonido y pausa</h3><p>Regalate un momento de quietud y atención plena.</p></div>
          </article>
          <article className="yoga-practica">
            <img src="/imagenes-sitio/yoga/Cuencoterapia4.jpg" alt="" />
            <div><h3>Cuencoterapia</h3><p>Dejá que el sonido acompañe un descanso profundo y reparador.</p></div>
          </article>
        </div>
        <Link className="terapias-button yoga-practicas-link" to="/actividades"><BsFlower1 aria-hidden="true" />Ver terapias holísticas <span aria-hidden="true">→</span></Link>
      </section>

      <section className="yoga-program-close">
        <Link className="yoga-program-button yoga-program-button-primary" to={actionTarget}>
          {token ? content.primaryActionBooking : content.primaryActionRegister}
        </Link>
        <Link className="terapias-button" to="/actividades"><BsFlower1 aria-hidden="true" />Explorá las terapias holísticas</Link>
        {!token && <Link className="yoga-program-back-inline" to="/login">Ingresá a tu cuenta</Link>}
        <Link className="yoga-program-back-inline" to="/">{content.backHome}</Link>
      </section>
    </div>
  )
}

export default YogaProgram
