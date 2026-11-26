<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Modification de votre entretien — {{ $appName }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f4f4;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f4f4; padding:24px 0;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px; background-color:#ffffff; border-radius:8px;">
                <tr>
                    <td style="padding:24px 24px 0 24px; text-align:center;">
                        {{-- Wordmark texte : voir entretien-planifie-html pour le motif. --}}
                        <span style="font-family:Arial, Helvetica, sans-serif; font-size:22px; font-weight:bold; color:#1b4332; letter-spacing:1px;">{{ $appName }}</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px; font-family:Arial, Helvetica, sans-serif;">
                        <p style="font-size:15px; color:#1a1a1a; line-height:1.5; margin:0 0 12px 0;">Bonjour,</p>
                        <p style="font-size:15px; color:#9a3412; line-height:1.5; margin:0 0 12px 0; font-weight:bold;">
                            Ceci est une MODIFICATION de votre convocation à l'entretien
                            {{ $appName }} : la date, l'heure et le lieu ci-dessous
                            REMPLACENT ceux qui vous avaient été communiqués précédemment.
                        </p>
                        <p style="font-size:15px; color:#1a1a1a; line-height:1.5; margin:0 0 12px 0;">
                            Votre entretien a été reprogrammé le
                            <strong>{{ $dateLongue }}</strong> à
                            <strong>{{ $heureFormatee }}</strong>.
                        </p>

                        @include('emails.entretien-lieu-consignes', ['site' => $site, 'lienMaps' => $lienMaps])

                        <p style="font-size:14px; color:#1a1a1a; line-height:1.5; margin:0 0 12px 0;">
                            Retrouvez ces informations à tout moment depuis votre espace
                            candidat : <a href="{{ $lien }}" style="color:#1b4332;">{{ $lien }}</a>
                        </p>
                        <p style="font-size:14px; color:#1a1a1a; line-height:1.5; margin:24px 0 0 0;">— L'équipe {{ $appName }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
