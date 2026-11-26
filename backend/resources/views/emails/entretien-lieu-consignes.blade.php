{{--
    Partiel PARTAGÉ entre entretien-planifie-html et entretien-replanifie-html
    (bloc lieu + consignes). Attendus : $site (nom, adresse) et $lienMaps.
--}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #d9d9d9; border-radius:6px; margin:20px 0;">
    <tr>
        <td style="padding:16px 20px; font-family:Arial, Helvetica, sans-serif; font-size:15px; color:#1a1a1a;">
            <strong style="font-size:16px;">{{ $site['nom'] }}</strong><br>
            <span style="color:#444444;">{{ $site['adresse'] }}</span><br><br>
            <a href="{{ $lienMaps }}" style="display:inline-block; padding:8px 16px; background-color:#1b4332; color:#ffffff; text-decoration:none; border-radius:4px; font-size:14px;">Voir sur Maps</a>
        </td>
    </tr>
</table>
<p style="font-family:Arial, Helvetica, sans-serif; font-size:14px; color:#1a1a1a; line-height:1.5; margin:0 0 12px 0;">
    Merci de vous munir d'une pièce d'identité en cours de validité et de vous
    présenter 15 minutes avant l'heure prévue.
</p>
<p style="font-family:Arial, Helvetica, sans-serif; font-size:14px; color:#1a1a1a; line-height:1.5; margin:0 0 12px 0;">
    En cas de question ou d'empêchement, appelez la CCI-CI au
    <strong>27 20 33 16 00</strong> et demandez une personne de la DAEPSP pour
    le projet CASA.
</p>
