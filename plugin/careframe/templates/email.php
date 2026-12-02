<?php
/**
 * E-mail wrapper. Copy to <theme>/careframe/email.php to customise.
 *
 * @var string $subject
 * @var string $body_html
 * @var string $business_name
 * @package Careframe
 */

defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', get_locale() ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $subject ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f4f2;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f2;padding:24px 12px;">
	<tr>
		<td align="center">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #e2e2de;border-radius:8px;">
				<tr>
					<td style="padding:28px 32px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:16px;line-height:1.55;color:#1f2937;">
						<p style="margin:0 0 20px;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6b7280;"><?php echo esc_html( $business_name ); ?></p>
						<?php echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the caller. ?>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
</body>
</html>
