#!/usr/bin/env bash
# VPC Gateway Endpoint S3 — Lambda em VPC privada sem NAT (S3 pelo prefixo da VPC, IPv4/IPv6).
# Subnets dual-stack + Egress-Only Internet Gateway para SQS/SMTP/Pusher via IPv6.

set -euo pipefail

REGION="${AWS_REGION:-sa-east-1}"
VPC_ID="${GESTAOHUB_VPC_ID:-}"
SUBNET_1="${GESTAOHUB_LAMBDA_SUBNET_1:-}"
SUBNET_2="${GESTAOHUB_LAMBDA_SUBNET_2:-}"
SERVICE_NAME="com.amazonaws.${REGION}.s3"
ENDPOINT_TAG_NAME="gestaohub-s3-gateway"

ROUTE_TABLE_IDS=""

while [[ $# -gt 0 ]]; do
    case "$1" in
        --route-table-ids)
            ROUTE_TABLE_IDS="$2"
            shift 2
            ;;
        --region)
            REGION="$2"
            shift 2
            ;;
        --vpc-id)
            VPC_ID="$2"
            shift 2
            ;;
        -h | --help)
            sed -n '1,12p' "$0"
            exit 0
            ;;
        *)
            echo "Opção desconhecida: $1" >&2
            exit 1
            ;;
    esac
done

if [[ -z "$VPC_ID" ]]; then
    echo "Defina GESTAOHUB_VPC_ID ou passe --vpc-id" >&2
    exit 1
fi

discover_route_tables() {
    local ids=()
    local sn rtb
    for sn in "$SUBNET_1" "$SUBNET_2"; do
        if [[ -z "$sn" ]]; then
            continue
        fi
        rtb="$(aws ec2 describe-route-tables \
            --region "$REGION" \
            --filters "Name=association.subnet-id,Values=${sn}" \
            --query 'RouteTables[0].RouteTableId' \
            --output text 2>/dev/null || true)"
        if [[ -z "$rtb" || "$rtb" == "None" ]]; then
            echo "Não foi possível obter route table da subnet ${sn}." >&2
            return 1
        fi
        ids+=("$rtb")
        echo "  subnet ${sn} → route table ${rtb}" >&2
    done
    printf '%s\n' "${ids[@]}" | sort -u | paste -sd, -
}

if [[ -z "$ROUTE_TABLE_IDS" ]]; then
    echo "Descobrindo route tables das subnets Lambda…" >&2
    if ! ROUTE_TABLE_IDS="$(discover_route_tables)"; then
        echo "Use: ./scripts/aws-s3-vpc-gateway-endpoint.sh --route-table-ids rtb-xxx,rtb-yyy" >&2
        exit 1
    fi
fi

IFS=',' read -r -a RTB_ARRAY <<< "$ROUTE_TABLE_IDS"
RTB_ARRAY=($(printf '%s\n' "${RTB_ARRAY[@]}" | sed '/^$/d' | sort -u))

echo "VPC: ${VPC_ID}"
echo "Serviço: ${SERVICE_NAME}"
echo "Route tables: ${RTB_ARRAY[*]}"

EXISTING="$(aws ec2 describe-vpc-endpoints \
    --region "$REGION" \
    --filters "Name=vpc-id,Values=${VPC_ID}" "Name=service-name,Values=${SERVICE_NAME}" \
    --query 'VpcEndpoints[?VpcEndpointType==`Gateway`].VpcEndpointId' \
    --output text 2>/dev/null || true)"

if [[ -n "$EXISTING" && "$EXISTING" != "None" ]]; then
    VPCE_ID="$(echo "$EXISTING" | awk '{print $1}')"
    echo "Gateway endpoint S3 já existe: ${VPCE_ID}"
    aws ec2 modify-vpc-endpoint \
        --region "$REGION" \
        --vpc-endpoint-id "$VPCE_ID" \
        --add-route-table-ids "${RTB_ARRAY[@]}"
    aws ec2 create-tags \
        --region "$REGION" \
        --resources "$VPCE_ID" \
        --tags "Key=Name,Value=${ENDPOINT_TAG_NAME}" 2>/dev/null || true
    echo "Endpoint atualizado."
    exit 0
fi

VPCE_ID="$(aws ec2 create-vpc-endpoint \
    --region "$REGION" \
    --vpc-id "$VPC_ID" \
    --service-name "$SERVICE_NAME" \
    --vpc-endpoint-type Gateway \
    --route-table-ids "${RTB_ARRAY[@]}" \
    --tag-specifications "ResourceType=vpc-endpoint,Tags=[{Key=Name,Value=${ENDPOINT_TAG_NAME}}]" \
    --query 'VpcEndpoint.VpcEndpointId' \
    --output text)"

echo "Gateway endpoint S3 criado: ${VPCE_ID}"