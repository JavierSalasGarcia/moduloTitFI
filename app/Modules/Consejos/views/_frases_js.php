<?php /* Piezas de redacción compartidas por la sesión y «Preparar respuestas»: toman lo que se solicita del caso para proponer el acuerdo habitual. */ ?>
  const ABREV = new Set(['dr', 'dra', 'mtro', 'mtra', 'ing', 'lic', 'prof', 'm', 'c', 'sr', 'sra', 'núm', 'num', 'art', 'etc', 'depto', 'dpto', 'en', 'ca']);
  function materia(a) {
    const d = document.createElement('div'); d.innerHTML = a.solicitud || ''; d.querySelectorAll('table').forEach(t => t.remove());
    const t = (d.textContent || '').replace(/\s+/g, ' ').trim();
    const m = t.match(/\b(?:solicitan?|presenta|informa(?:\s+sobre)?|plantea|propone)\b[:,]?\s+(.+)$/iu);
    if (!m) return '';
    let r = m[1];
    r = r.replace(/^(?:a|ante)\s+los\s+h\.?\s*h\.?\s*consejos\s+acad[eé]mico\s+y\s+de\s+gobierno\s*,?\s*/iu, '');   // «solicita a los H.H. Consejos Académico y de Gobierno,»
    r = r.replace(/\s+(?:de|a)\s+los\s+h\.?\s*h\.?\s*consejos\s+acad[eé]mico\s+y\s+de\s+gobierno\b/iu, '');               // «el aval de los H.H. Consejos … del dictamen»
    r = r.replace(/^se\s+avalen?\s+/iu, '');
    r = r.replace(/^(?:la|su|el)\s+(?=(?:autorizaci[oó]n|aprobaci[oó]n|aval|validaci[oó]n|designaci[oó]n|revalidaci[oó]n|reconocimiento))/iu, '');   // «la autorización para…» → «autorización para…»
    const re = /([^\s.]+)\.\s+(?=\S)/g; let x;
    while ((x = re.exec(r))) {            // se queda con la primera oración (sin cortar en «Dr.», «Ing.», «M. en I.»…)
      const w = x[1].toLowerCase();
      const abreviatura = /^[a-záéíóúñ]+$/.test(w) && (w.length < 4 || ABREV.has(w));   // «Dr.», «Ing.», «M. en I.»…; «2027-B.» o «Facultad.» sí cierran la oración
      if (!abreviatura) { r = r.slice(0, x.index + x[1].length); break; }
    }
    return r.replace(/[\s.,;:]+$/, '');
  }
  // Fórmula de las actas de 2026: «El H. Consejo Académico otorga el aval a / para …» repitiendo lo que se solicita.
  function tramoAval(a) {
    const m = materia(a); if (!m) return 'a la solicitud de ';
    let x;
    if ((x = m.match(/^aval\s+(?:a|de)\s+(.+)$/iu))) return 'a ' + x[1];
    if ((x = m.match(/^(?:aval|autorizaci[oó]n)\s+para\s+(.+)$/iu))) return 'para ' + x[1];
    if ((x = m.match(/^aprobaci[oó]n\s+de\s+(.+)$/iu))) return 'a ' + x[1];
    return 'a la solicitud de ' + m;
  }
